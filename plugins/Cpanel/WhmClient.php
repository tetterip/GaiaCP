<?php

namespace Plugins\Cpanel;

use App\Models\Server;
use App\Provisioning\ProvisioningException;
use App\Support\ModuleLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Minimal WHM API 1 client: POST https://host:2087/json-api/<function>?api.version=1
 * with "Authorization: whm <user>:<token>". Parameters go in the POST body so
 * passwords never end up in URLs or web server logs.
 */
class WhmClient
{
    public function __construct(private Server $server) {}

    /** The WHM user the API token belongs to (root or a reseller). */
    public function username(): string
    {
        return (string) $this->server->username ?: 'root';
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array<string, mixed> the response's "data" member
     */
    public function call(string $function, array $params = [], int $timeout = 30): array
    {
        $url = sprintf('https://%s:%d/json-api/%s?api.version=1', $this->server->hostname, $this->server->port, $function);

        try {
            $response = Http::withHeaders(['Authorization' => "whm {$this->server->username}:{$this->server->api_token}"])
                ->withOptions(['verify' => $this->server->verify_tls])
                // create_user_session's url is a one-time login
                ->withMiddleware(ModuleLogger::middleware('cpanel', $function, [$this->server->api_token, ...ModuleLogger::secretsIn($params)], $function === 'create_user_session' ? ['url'] : []))
                ->acceptJson()
                ->asForm()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post($url, $params);
        } catch (ConnectionException $e) {
            // Keep "cURL error 28: Operation timed out…" but drop the curl.se link and URL that follow.
            $reason = preg_replace('/\s*\(see https:\/\/curl\.se.*$/s', '', $e->getMessage());

            throw new ProvisioningException("Cannot reach {$this->server->hostname}:{$this->server->port}: {$reason}", previous: $e);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProvisioningException("WHM rejected the API token for {$this->server->hostname} (HTTP {$response->status()}).");
        }

        if ($response->failed()) {
            throw new ProvisioningException("WHM {$function} failed with HTTP {$response->status()}.");
        }

        $json = $response->json();

        if (! is_array($json) || ! isset($json['metadata'])) {
            throw new ProvisioningException("WHM {$function} returned an unexpected response.");
        }

        if ((int) ($json['metadata']['result'] ?? 0) !== 1) {
            $reason = trim((string) ($json['metadata']['reason'] ?? 'unknown error'));

            throw new ProvisioningException("WHM {$function}: {$reason}");
        }

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /** @var array<string, array{0: string, 1: string}> the cpsess token and cookie of each session opened for WP Toolkit */
    private array $wpToolkitSessions = [];

    /**
     * A call to WP Toolkit's REST API. With $user, first inside that account's own cPanel
     * (https://host:2083/cpsess…/3rdparty/wpt/index.php/v1/…), which sees only that account's sites; only when cPanel
     * refuses (remembered for a day: WP Toolkit not in the account's feature list) inside WHM
     * (https://host:2087/cpsess…/cgi/wpt/index.php/v1/…, every site), which needs the token's user to have the
     * "wp-toolkit" privilege, as root has and a reseller usually not. Either takes a session, not the API token:
     * create_user_session, whose URL is opened once (without following its redirect) for the session cookie.
     * Redirects of the call are not followed: the login call answers with one.
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, location: ?string, json: mixed}
     */
    public function wpToolkit(string $method, string $path, array $body = [], int $timeout = 30, ?string $user = null): array
    {
        $denied = "cpanel-wpt-cpanel-denied:{$this->server->id}:{$user}";

        if ($user !== null && ! Cache::has($denied)) {
            try {
                return $this->wpToolkitAt('cpaneld', $user, $method, $path, $body, $timeout);
            } catch (WpToolkitDenied) {
                Cache::put($denied, true, now()->addDay());
            }
        }

        try {
            return $this->wpToolkitAt('whostmgrd', $this->username(), $method, $path, $body, $timeout);
        } catch (WpToolkitDenied $e) {
            throw new ProvisioningException($e->getMessage());
        }
    }

    /**
     * @param  'whostmgrd'|'cpaneld'  $service
     * @param  array<string, mixed>  $body
     * @return array{status: int, location: ?string, json: mixed}
     */
    private function wpToolkitAt(string $service, string $user, string $method, string $path, array $body, int $timeout): array
    {
        [$base, $cookie] = $this->wpToolkitSessions["{$service}:{$user}"] ??= $this->session($service, $user);
        $app = $service === 'whostmgrd' ? 'cgi/wpt/index.php' : '3rdparty/wpt/index.php';
        $cookieName = $service === 'whostmgrd' ? 'whostmgrsession' : 'cpsession';

        $secrets = [$this->server->api_token, $base, $cookie, ...ModuleLogger::secretsIn($body)];

        try {
            $response = Http::withHeaders(['Cookie' => "{$cookieName}={$cookie}"])
                ->withOptions(['verify' => $this->server->verify_tls])
                ->withMiddleware(ModuleLogger::middleware('cpanel', 'wp-toolkit '.$method.' '.$path, $secrets, str_ends_with($path, '/login') ? ['url', 'link', 'loginUrl'] : []))
                ->acceptJson()
                // WP Toolkit refuses a POST without a JSON (or form) body, even an empty one (HTTP 415)
                ->when($method !== 'GET', fn ($request) => $request->withBody((string) json_encode($body === [] ? new \stdClass : $body), 'application/json'))
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout($timeout)
                ->send($method, "{$base}/{$app}/v1/".ltrim($path, '/'));
        } catch (ConnectionException $e) {
            $reason = preg_replace('/\s*\(see https:\/\/curl\.se.*$/s', '', $e->getMessage());

            throw new ProvisioningException("Cannot reach {$this->server->hostname}: {$reason}", previous: $e);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new WpToolkitDenied($service === 'whostmgrd'
                ? "WHM refused WP Toolkit to {$user} (HTTP {$response->status()}): it needs the wp-toolkit privilege."
                : "cPanel refused WP Toolkit to {$user} (HTTP {$response->status()}).");
        }

        if ($response->status() === 404) {
            throw new ProvisioningException("WP Toolkit is not installed on {$this->server->hostname}.");
        }

        if ($response->status() >= 400) {
            $error = is_array($response->json()) ? ($response->json('message') ?? $response->json('error') ?? '') : '';

            throw new ProvisioningException(trim("WP Toolkit {$path} failed with HTTP {$response->status()}. ".(is_string($error) ? $error : '')));
        }

        return ['status' => $response->status(), 'location' => $response->header('Location') ?: null, 'json' => $response->json()];
    }

    /**
     * A new WHM or cPanel session for $user: its base URL (https://host:port/cpsess…) and session cookie.
     *
     * @param  'whostmgrd'|'cpaneld'  $service
     * @return array{0: string, 1: string}
     */
    private function session(string $service, string $user): array
    {
        $url = (string) ($this->call('create_user_session', ['user' => $user, 'service' => $service])['url'] ?? '');
        $cookieName = $service === 'whostmgrd' ? 'whostmgrsession' : 'cpsession';

        if (! preg_match('#^(https?://[^/]+/cpsess\d+)/#', $url, $m)) {
            throw new ProvisioningException('WHM create_user_session returned no session URL.');
        }

        try {
            $response = Http::withOptions(['verify' => $this->server->verify_tls])
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(30)
                ->get($url);
        } catch (ConnectionException $e) {
            throw new ProvisioningException("Cannot reach {$this->server->hostname} to open a session for WP Toolkit.", previous: $e);
        }

        foreach ($response->toPsrResponse()->getHeader('Set-Cookie') as $header) {
            if (preg_match('/(?:^|;\s*)'.$cookieName.'=([^;]+)/', (string) $header, $c)) {
                return [$m[1], $c[1]];
            }
        }

        throw new ProvisioningException("WHM opened no {$service} session for WP Toolkit.");
    }
}

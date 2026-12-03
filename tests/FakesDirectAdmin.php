<?php

namespace Tests;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A tiny in-memory DirectAdmin legacy API (/CMD_API_*): the login's users with their config and usage, its packages
 * and IPs, answering URL-encoded like DirectAdmin ("error=1&text=…&details=…" on failure). $daCalls records
 * [command, method, params].
 */
trait FakesDirectAdmin
{
    /** @var array<string, array<string, string>> username => SHOW_USER_CONFIG fields (domain, package, suspended, quota, …) plus 'password' */
    protected array $daUsers = [];

    /** @var array<string, array<string, string>> username => SHOW_USER_USAGE fields */
    protected array $daUsage = [];

    /** @var list<string> */
    protected array $daPackages = ['basic', 'pro'];

    /** @var list<string> reseller packages (PACKAGES_RESELLER) */
    protected array $daResellerPackages = ['reseller-s', 'reseller-l'];

    /** @var list<string> */
    protected array $daIps = ['203.0.113.10', '203.0.113.11'];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    protected array $daCalls = [];

    /** @var array<string, string> command => error text */
    protected array $daFailures = [];

    /** Whether /api/login (DirectAdmin's JSON API) answers; an older DirectAdmin has none. */
    protected bool $daJsonLogin = true;

    /** Answered to every request instead (e.g. a rejected login or a web page). */
    protected ?PromiseInterface $daRawResponse = null;

    protected function fakeDirectAdmin(): void
    {
        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/api/login') {
                $this->daCalls[] = ['api/login', $request->method(), $request->data()];
                $user = $this->daUsers[$request->data()['username'] ?? ''] ?? null;

                return $this->daJsonLogin && $user !== null && ($user['password'] ?? null) === ($request->data()['password'] ?? null)
                    ? Http::response(['loginURL' => 'https://da.test:2222/api/login/url?key=ONETIME'])
                    : Http::response(['error' => 'Not found'], 404);
            }

            if (! str_starts_with($path, '/CMD_API_')) {
                return null;
            }

            $command = substr($path, strlen('/CMD_API_'));
            parse_str($request->method() === 'POST' ? $request->body() : (string) parse_url($request->url(), PHP_URL_QUERY), $params);
            $this->daCalls[] = [$command, $request->method(), $params];

            if ($this->daRawResponse !== null) {
                return $this->daRawResponse;
            }

            if (isset($this->daFailures[$command])) {
                return $this->daError($this->daFailures[$command]);
            }

            return $this->daHandle($command, $params);
        });
    }

    /** @param  array<string, mixed>  $params */
    private function daHandle(string $command, array $params): PromiseInterface
    {
        $user = (string) ($params['user'] ?? $params['username'] ?? $params['select0'] ?? '');

        switch ($command) {
            case 'LOAD_AVERAGE':
                return $this->daOk(['one' => '0.80', 'five' => '0.60', 'fifteen' => '0.40']);
            case 'SHOW_USERS':
                return $this->daList(array_keys(array_filter($this->daUsers, fn (array $u) => ($u['usertype'] ?? 'user') !== 'reseller')));
            case 'SHOW_RESELLERS':
                return $this->daList(array_keys(array_filter($this->daUsers, fn (array $u) => ($u['usertype'] ?? 'user') === 'reseller')));
            case 'PACKAGES_RESELLER':
                return $this->daList($this->daResellerPackages);
            case 'PACKAGES_USER':
                return $this->daList($this->daPackages);
            case 'SHOW_RESELLER_IPS':
                return $this->daList($this->daIps);
            case 'SHOW_USER_CONFIG':
                if (! isset($this->daUsers[$user])) {
                    return $this->daError('Unable to show user', "{$user} is not a valid user");
                }
                $config = $this->daUsers[$user];
                unset($config['password']);

                return $this->daOk($config);
            case 'SHOW_USER_USAGE':
                return $this->daOk($this->daUsage[$user] ?? ['quota' => '0', 'bandwidth' => '0']);
            case 'ACCOUNT_USER':
            case 'ACCOUNT_RESELLER':
                $reseller = $command === 'ACCOUNT_RESELLER';
                if (isset($this->daUsers[$user])) {
                    return $this->daError('Unable to Create User', 'That username already exists on the system');
                }
                if (! in_array($params['package'] ?? '', $reseller ? $this->daResellerPackages : $this->daPackages, true)) {
                    return $this->daError('Unable to Create User', 'Package does not exist');
                }
                if ($reseller && ! in_array($params['ip'] ?? '', ['shared', 'sharedreseller', 'assign'], true)) {
                    return $this->daError('Unable to Create Reseller', 'Invalid ip choice');
                }
                $this->daUsers[$user] = [
                    'username' => $user, 'usertype' => $reseller ? 'reseller' : 'user', 'domain' => (string) $params['domain'], 'package' => (string) $params['package'],
                    'email' => (string) $params['email'], 'ip' => (string) $params['ip'], 'suspended' => 'no', 'password' => (string) $params['passwd'],
                    'quota' => '1000', 'bandwidth' => 'unlimited', 'nemails' => '10', 'mysql' => '5', 'vdomains' => '1', 'domainptr' => '0', 'nsubdomains' => 'unlimited',
                ];

                return $this->daOk(['text' => 'User created successfully']);
            case 'SELECT_USERS':
                if (! isset($this->daUsers[$user])) {
                    return $this->daError('Error with selection', "{$user} does not exist");
                }
                if (($params['delete'] ?? null) === 'yes' && ($params['confirmed'] ?? null) === 'Confirm') {
                    unset($this->daUsers[$user]);
                } elseif (isset($params['dosuspend']) || isset($params['dounsuspend'])) {
                    $this->daUsers[$user]['suspended'] = isset($params['dosuspend']) ? 'yes' : 'no';
                } else {
                    return $this->daError('Error with selection', 'Nothing to do');
                }

                return $this->daOk(['text' => 'Success']);
            case 'MODIFY_USER':
            case 'MODIFY_RESELLER':
                if (($params['action'] ?? null) !== 'package' || ! in_array($params['package'] ?? '', $command === 'MODIFY_RESELLER' ? $this->daResellerPackages : $this->daPackages, true)) {
                    return $this->daError('Unable to modify user', 'Package does not exist');
                }
                $this->daUsers[$user]['package'] = (string) $params['package'];

                return $this->daOk(['text' => 'User modified']);
            case 'USER_PASSWD':
                $this->daUsers[$user]['password'] = (string) $params['passwd'];

                return $this->daOk(['text' => 'Password changed']);
        }

        return $this->daError('Unknown command', $command);
    }

    /** @param  list<string>  $items */
    private function daList(array $items): PromiseInterface
    {
        return Http::response(implode('&', array_map(fn (string $item) => 'list[]='.urlencode($item), $items)), 200, ['Content-Type' => 'text/plain']);
    }

    /** @param  array<string, string>  $fields */
    private function daOk(array $fields): PromiseInterface
    {
        return Http::response(http_build_query(['error' => '0'] + $fields), 200, ['Content-Type' => 'text/plain']);
    }

    private function daError(string $text, string $details = ''): PromiseInterface
    {
        return Http::response(http_build_query(['error' => '1', 'text' => $text, 'details' => $details]), 200, ['Content-Type' => 'text/plain']);
    }

    /** @return list<string> the commands called, in order */
    protected function daCommands(): array
    {
        return array_column($this->daCalls, 0);
    }
}

<?php

namespace App\Support;

use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Plugins\Plugin;
use App\Plugins\PluginManager;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Anonymous usage statistics (Settings → System → Usage statistics, docs/admin-guide/en/14-maintenance.md): once
 * a week, when the admin agreed, gaiacp:usage-statistics sends payload() to gaiacp.digital, which shows the totals on a
 * public page (gaiacp.digital/stats). Only versions, language, country, currency, the bundled plugins that are on and
 * counts in ranges: never a domain, address, email, name or amount. The installer asks (ticked, with what is sent in
 * view); an install that was never asked (`usage_statistics.enabled` null) sends nothing, and its super admins are
 * asked once in the What's new window. GAIACP_USAGE_STATISTICS=false turns it off for good, without asking.
 */
class UsageStatistics
{
    /** Kept outside Settings::KEYS: written by GaiaCP itself, never by a form. */
    public const INSTALL_ID = 'usage_statistics.install_id';

    public const SENT_AT = 'usage_statistics.sent_at';

    /** Days between two sends; the command runs daily and skips the days in between. */
    public const EVERY_DAYS = 7;

    /** Whether this install may send them at all: not when the host turned it off, never on the public demo. */
    public static function allowed(): bool
    {
        return (bool) config('gaiacp.usage_statistics.allowed') && ! Demo::enabled();
    }

    /** Whether they are sent: the admin said yes. */
    public static function enabled(): bool
    {
        return self::allowed() && config('gaiacp.usage_statistics.enabled') === true;
    }

    /** Whether an admin answered yet (the installer, Settings or the What's new question). */
    public static function answered(): bool
    {
        return config('gaiacp.usage_statistics.enabled') !== null;
    }

    /** Whether the signed-in user is asked in the What's new window: a super admin of an install nobody answered for. */
    public static function asksNow(): bool
    {
        $user = auth()->user();

        return self::allowed() && ! self::answered()
            && $user instanceof User && $user->role === UserRole::Admin && $user->super_admin;
    }

    /** The answer, from the installer, Settings or What's new. */
    public static function answer(bool $share): void
    {
        Settings::save(['usage_statistics.enabled' => $share]);
    }

    /**
     * What is sent, exactly as sent.
     *
     * @return array{id: string, version: string, php: string, database: string, language: string, country: ?string, currency: string, plugins: list<string>, clients: string, services: string, servers: string}
     */
    public static function payload(): array
    {
        return [
            'id' => self::installId(),
            'version' => Version::current(),
            'php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'database' => self::database(),
            'language' => (string) config('app.locale'),
            'country' => config('gaiacp.region.country') ?: null,
            'currency' => Currencies::base(),
            'plugins' => self::plugins(),
            'clients' => self::range(Client::query()->count()),
            'services' => self::range(Service::query()->where('status', ServiceStatus::Active)->count()),
            'servers' => self::range(Server::query()->count()),
        ];
    }

    /** payload() as the admin reads it: indented JSON. */
    public static function preview(): string
    {
        return (string) json_encode(self::payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** A count as a range, so no install can be told apart by its exact numbers. */
    public static function range(int $count): string
    {
        return match (true) {
            $count === 0 => '0',
            $count <= 10 => '1-10',
            $count <= 50 => '11-50',
            $count <= 200 => '51-200',
            $count <= 1000 => '201-1000',
            default => '1000+',
        };
    }

    /** Whether a week has passed since the last send (or nothing was sent yet). */
    public static function due(): bool
    {
        $sent = self::stored(self::SENT_AT);

        return $sent === null || Carbon::parse($sent)->addDays(self::EVERY_DAYS)->subHours(2)->isPast();
    }

    /** Sends payload(); the error, when the receiver could not be reached or refused it. */
    public static function send(): ?string
    {
        $url = (string) config('gaiacp.usage_statistics.url');

        try {
            Http::timeout(10)
                ->acceptJson()
                ->withUserAgent('GaiaCP/'.Version::current())
                ->withMiddleware(ModuleLogger::middleware('usage_statistics', 'send'))
                ->post($url, self::payload())
                ->throw();
        } catch (RequestException $e) {
            return 'HTTP '.$e->response->status();
        } catch (Throwable $e) {
            return $e->getMessage();
        }

        Setting::query()->updateOrCreate(['key' => self::SENT_AT], ['value' => now()->toIso8601String()]);

        return null;
    }

    /** When they were last sent, null when never. */
    public static function sentAt(): ?Carbon
    {
        $sent = self::stored(self::SENT_AT);

        return $sent === null ? null : Carbon::parse($sent);
    }

    /** A random ID made for this install the first time it is needed: it only tells one install's sends apart. */
    private static function installId(): string
    {
        $id = self::stored(self::INSTALL_ID);

        if (! is_string($id) || ! Str::isUuid($id)) {
            $id = (string) Str::uuid();
            Setting::query()->updateOrCreate(['key' => self::INSTALL_ID], ['value' => $id]);
        }

        return $id;
    }

    /** "mysql 8.4", "mariadb 10.11", "sqlite 3.45": the database and its version, no more. */
    private static function database(): string
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        try {
            $version = (string) $connection->getServerVersion();
        } catch (Throwable) {
            $version = '';
        }

        if ($driver === 'mysql' && str_contains(strtolower($version), 'mariadb')) {
            $driver = 'mariadb';
        }

        preg_match('/(\d+)\.(\d+)/', $version, $match);

        return trim($driver.' '.($match ? $match[1].'.'.$match[2] : ''));
    }

    /** @return list<string> the ids of the bundled plugins that are on (others are someone's own: never named) */
    private static function plugins(): array
    {
        $manager = app(PluginManager::class);

        return $manager->enabledPlugins()
            ->filter(fn (Plugin $plugin) => $manager->bundled($plugin))
            ->map(fn (Plugin $plugin) => $plugin->id())
            ->sort()
            ->values()
            ->all();
    }

    private static function stored(string $key): mixed
    {
        try {
            return Setting::query()->find($key)?->value;
        } catch (Throwable) {
            return null;
        }
    }
}

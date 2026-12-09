<?php

namespace App\Support;

use App\Models\Server;
use App\Provisioning\ListsDomains;
use App\Provisioning\ProvisionerFactory;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The domains served by the accounts on the active servers whose panel can list them (App\Provisioning\ListsDomains):
 * main, addon, parked and alias domains alike. Each server's list is read at most every few hours and kept in the cache
 * as a plain array (some hosts can't read back cached objects); a panel that can't be read keeps its last list.
 */
final class HostedDomains
{
    /** Hours a server's list is used before it is read again. */
    public const FRESH_HOURS = 6;

    /** Hours before a server that couldn't be read is tried again. */
    public const RETRY_HOURS = 1;

    /** @return array<string, true> normalized domain names */
    public static function names(): array
    {
        $names = [];

        foreach (Server::query()->where('active', true)->get() as $server) {
            foreach (self::forServer($server) as $name) {
                $names[$name] = true;
            }
        }

        return $names;
    }

    /** @return list<string> normalized domain names of this server's accounts; none when its panel can't list them */
    public static function forServer(Server $server, bool $fresh = false): array
    {
        $key = self::cacheKey($server);
        $cached = Cache::get($key);
        $cached = is_array($cached) && is_array($cached['domains'] ?? null) && is_int($cached['at'] ?? null) ? $cached : null;

        if (! $fresh && $cached !== null && $cached['at'] > now()->subHours(self::FRESH_HOURS)->getTimestamp()) {
            return $cached['domains'];
        }

        $panel = rescue(fn () => app(ProvisionerFactory::class)->forServer($server), null, report: false);

        if (! $panel instanceof ListsDomains) {
            return [];
        }

        try {
            $domains = collect(ModuleLogger::quietly(fn () => $panel->domains()))
                ->map(fn ($domain) => DomainName::normalize((string) $domain))
                ->filter()->unique()->values()->all();
            $at = now()->getTimestamp();
        } catch (Throwable) {
            // Keep what was read last time, and try again a little later.
            $domains = $cached['domains'] ?? [];
            $at = now()->subHours(self::FRESH_HOURS - self::RETRY_HOURS)->getTimestamp();
        }

        Cache::put($key, ['domains' => $domains, 'at' => $at], now()->addWeek());

        return $domains;
    }

    public static function forget(Server $server): void
    {
        Cache::forget(self::cacheKey($server));
    }

    private static function cacheKey(Server $server): string
    {
        return 'gaiacp.hosted_domains.'.$server->getKey();
    }
}

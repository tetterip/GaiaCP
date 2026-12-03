<?php

namespace App\Provisioning;

use App\Models\Server;
use Illuminate\Support\Facades\Cache;

/**
 * Package names on a server, for form suggestions, with each one's size where the panel gives it (DescribesPackages).
 * With $reseller, what a reseller account is made from (ProvisionsResellers::resellerPackages(), no sizes); a panel
 * that makes no resellers offers none. Cached for ten minutes as plain arrays; an unreachable or unsupported server
 * simply offers no suggestions.
 */
class PackageOptions
{
    /** @return list<string> */
    public static function forServer(int|string|null $serverId, bool $reseller = false): array
    {
        // A name like "100" comes back from the array keys as a number
        return array_map('strval', array_keys(self::read($serverId, $reseller)));
    }

    /** @return array<string, ?PackageLimits> each package's limits by name, null where the panel gives none */
    public static function limits(int|string|null $serverId, bool $reseller = false): array
    {
        return array_map(fn (?array $limits) => $limits === null ? null : PackageLimits::fromArray($limits), self::read($serverId, $reseller));
    }

    /** @return array<string, string> name => "name · 5 GB disk · 50 GB bandwidth" (the bare name when the size is not known) */
    public static function labels(int|string|null $serverId, bool $reseller = false): array
    {
        $labels = [];
        foreach (self::limits($serverId, $reseller) as $name => $limits) {
            $labels[(string) $name] = ($label = $limits?->label()) === null ? (string) $name : "{$name} · {$label}";
        }

        return $labels;
    }

    /**
     * For a product on several servers: the packages every one of them has, by the name the product stores. A cPanel
     * reseller login's "{login}_" prefix is left out (CpanelProvisioner::panelPackage() puts it back), so ttrpgr_pyrgi
     * on one server and ttrpeu_pyrgi on another are both "pyrgi". Sizes are the first server's.
     *
     * @param  list<int|string>  $serverIds
     * @return array<string, string>
     */
    public static function commonLabels(array $serverIds, bool $reseller = false): array
    {
        $serverIds = array_values(array_unique(array_filter($serverIds)));

        if (count($serverIds) < 2) {
            return self::labels($serverIds[0] ?? null, $reseller);
        }

        $common = null;
        foreach ($serverIds as $serverId) {
            $names = [];
            foreach (self::limits($serverId, $reseller) as $name => $limits) {
                $names[self::withoutResellerPrefix(Server::find($serverId), (string) $name)] = $limits;
            }
            $common = $common === null ? $names : array_intersect_key($common, $names);
        }

        $labels = [];
        foreach ($common as $name => $limits) {
            $labels[(string) $name] = ($label = $limits?->label()) === null ? (string) $name : "{$name} · {$label}";
        }

        return $labels;
    }

    /** "ttrpgr_pyrgi" on a cPanel server whose login is ttrpgr is "pyrgi"; any other name stays as it is. */
    private static function withoutResellerPrefix(?Server $server, string $name): string
    {
        $login = (string) $server?->username;

        return $server?->type === 'cpanel' && $login !== '' && $login !== 'root' && str_starts_with($name, "{$login}_")
            ? substr($name, strlen($login) + 1)
            : $name;
    }

    /** The label of one package, or its bare name when the server does not list it. */
    public static function label(int|string|null $serverId, ?string $package, bool $reseller = false): ?string
    {
        return blank($package) ? null : (self::labels($serverId, $reseller)[$package] ?? $package);
    }

    /**
     * The server's named lists of reseller privileges (ProvisionsResellers::resellerPrivileges(): WHM's ACL lists), cached
     * like the packages; [] where the panel has none or can't be reached.
     *
     * @return list<string>
     */
    public static function resellerPrivileges(int|string|null $serverId): array
    {
        $server = $serverId ? Server::find($serverId) : null;

        if (! $server) {
            return [];
        }

        return Cache::remember("gaiacp.reseller-privileges.{$server->id}.{$server->updated_at?->timestamp}", now()->addMinutes(10), function () use ($server) {
            try {
                $panel = app(ProvisionerFactory::class)->forServer($server);

                return $panel instanceof ProvisionsResellers ? array_map('strval', $panel->resellerPrivileges()) : [];
            } catch (ProvisioningException) {
                return [];
            }
        });
    }

    /** @return array<string, ?array<string, mixed>> */
    private static function read(int|string|null $serverId, bool $reseller = false): array
    {
        $server = $serverId ? Server::find($serverId) : null;

        if (! $server) {
            return [];
        }

        $kind = $reseller ? 'reseller' : 'v2';

        return Cache::remember("gaiacp.packages.{$kind}.{$server->id}.{$server->updated_at?->timestamp}", now()->addMinutes(10), function () use ($server, $reseller) {
            try {
                $panel = app(ProvisionerFactory::class)->forServer($server);

                if ($reseller) {
                    return $panel instanceof ProvisionsResellers ? array_fill_keys($panel->resellerPackages(), null) : [];
                }

                if ($panel instanceof DescribesPackages) {
                    return array_map(fn (PackageLimits $limits) => $limits->toArray(), $panel->packageLimits());
                }

                return array_fill_keys($panel->packages(), null);
            } catch (ProvisioningException) {
                return [];
            }
        });
    }
}

<?php

namespace App\Support;

/**
 * Whose requests count together where GaiaCP limits or bans by address (login security, `throttle:` routes, contact
 * form, searches, coupon codes…): an IPv4 address on its own, an IPv6 one with its whole /64, since one connection
 * gets at least that many and could take a new address for every request.
 */
final class IpNetwork
{
    /** "203.0.113.9" for an IPv4 address, "2001:db8:1:2::/64" for an IPv6 one; anything else as it is ('' for null). */
    public static function of(?string $ip): string
    {
        $ip = trim((string) $ip);
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return $ip;
        }

        // IPv4 written as IPv6 (::ffff:203.0.113.9)
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        return strlen($packed) === 4
            ? (string) inet_ntop($packed)
            : inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}

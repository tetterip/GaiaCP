<?php

namespace Tests\Unit;

use App\Support\IpNetwork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IpNetworkTest extends TestCase
{
    #[DataProvider('addresses')]
    public function test_an_ipv6_address_counts_as_its_network_and_an_ipv4_one_as_itself(?string $ip, string $expected): void
    {
        $this->assertSame($expected, IpNetwork::of($ip));
    }

    /** @return array<string, array{?string, string}> */
    public static function addresses(): array
    {
        return [
            'IPv4' => ['203.0.113.9', '203.0.113.9'],
            'IPv4 with spaces' => [' 203.0.113.9 ', '203.0.113.9'],
            'IPv6' => ['2001:DB8:1:2:aaaa:bbbb:cccc:dddd', '2001:db8:1:2::/64'],
            'the same network, short' => ['2001:db8:1:2::1', '2001:db8:1:2::/64'],
            'the next network' => ['2001:db8:1:3::1', '2001:db8:1:3::/64'],
            'IPv4 written as IPv6' => ['::ffff:203.0.113.9', '203.0.113.9'],
            'already a network' => ['2001:db8:1:2::/64', '2001:db8:1:2::/64'],
            'no address' => [null, ''],
        ];
    }
}

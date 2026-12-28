<?php

namespace Tests\Unit\Support;

use App\Support\ClientNetwork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientNetworkTest extends TestCase
{
    #[DataProvider('addresses')]
    public function test_names_the_network_of_an_address(string $address, string $network): void
    {
        $this->assertSame($network, ClientNetwork::ofAddress($address));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'ipv4 stays one address' => ['192.0.2.7', '192.0.2.7'],
            'ipv4 written as ipv6' => ['::ffff:192.0.2.7', '192.0.2.7'],
            'ipv6 counts per /64' => ['2001:db8:1:2:aaaa:bbbb:cccc:dddd', '2001:db8:1:2::/64'],
            'loopback' => ['::1', '::/64'],
            'nothing known' => ['', ''],
        ];
    }
}

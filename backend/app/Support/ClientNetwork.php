<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * What a rate limit counts instead of the bare address of a guest. An ordinary IPv6 connection owns a whole /64, so a limit
 * per address never stops someone who takes a new one for every attempt.
 */
final class ClientNetwork
{
    /** The 12 bytes in front of an IPv4 address that is written as IPv6 (::ffff:192.0.2.1). */
    private const string MAPPED_IPV4 = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    public static function of(Request $request): string
    {
        return self::ofAddress((string) $request->ip());
    }

    public static function ofAddress(string $address): string
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($address);
        if ($packed === false) {
            return $address;
        }
        if (str_starts_with($packed, self::MAPPED_IPV4)) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}

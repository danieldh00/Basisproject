<?php

namespace App\Domains\Recipe;

/**
 * Decides whether a host may be fetched by the server (ADR 0061): every address it resolves to must be a public one.
 * Private, loopback, link-local and reserved ranges are refused, so a link cannot make the server call the LAN or the
 * cloud metadata address. The caller connects to the address returned here, not to the name, so the answer cannot change
 * between the check and the request (DNS rebinding).
 */
final class PublicHost
{
    /** The first public address of the host, or null when it has none or any address is not public. */
    public static function address(string $host): ?string
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        if ($addresses === []) {
            return null;
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false) {
                return null;
            }
        }

        return $addresses[0];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];
        foreach (is_array($records) ? $records : [] as $record) {
            $address = is_string($record['ip'] ?? null) ? $record['ip'] : ($record['ipv6'] ?? null);
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }
}

<?php

namespace App\Domains\Monitor;

use Closure;

/**
 * Which addresses the monitor may call (ADR 0071). Only the owner enters them, but the queue worker sits inside the
 * server network, so a URL must never reach the machine itself or the link-local range (cloud metadata): scheme
 * http(s), no user info, and no loopback, link-local, unspecified or reserved address, checked on the typed host and on
 * what its name resolves to. Private LAN addresses stay allowed on purpose: monitoring own systems is the use.
 */
final class MonitorUrl
{
    /** @var (Closure(string): list<string>)|null Replaces the DNS lookup in tests. */
    public static ?Closure $resolver = null;

    /** Whether the text is a usable address for a monitor. */
    public static function acceptable(string $url): bool
    {
        if (strlen($url) > 500 || preg_match('/^https?:\/\/[^\s]+$/i', $url) !== 1) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = trim($parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return ! self::blocked($host);
        }

        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/i', $host) === 1
            && strtolower($host) !== 'localhost';
    }

    /** Whether the address is one the monitor must not call. */
    public static function blocked(string $ip): bool
    {
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $mapped) === 1) {
            $ip = $mapped[1];
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * Checked right before a call: the addresses behind the URL, or null when it may not be called (one of them is
     * blocked). Empty when the name does not resolve. The caller connects to these addresses and not to the name, so
     * the answer cannot change between the check and the call.
     *
     * @return list<string>|null
     */
    public static function addresses(string $url): ?array
    {
        if (! self::acceptable($url)) {
            return null;
        }
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $addresses = self::resolve($host);
        foreach ($addresses as $ip) {
            if (self::blocked($ip)) {
                return null;
            }
        }

        return $addresses;
    }

    /**
     * Options for the HTTP client that tie the name in the URL to the checked addresses (none for a typed address).
     *
     * @param  non-empty-list<string>  $addresses
     * @return array<string, mixed>
     */
    public static function pinned(string $url, array $addresses): array
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return [];
        }
        $port = is_array($parts) ? ($parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'http' ? 80 : 443)) : 443;

        return ['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.implode(',', array_map(self::bracketed(...), $addresses))]]];
    }

    /** An IPv6 address as it is written in front of a port. */
    public static function bracketed(string $address): string
    {
        return str_contains($address, ':') ? '['.$address.']' : $address;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $addresses = gethostbynamel($host);
        $found = $addresses === false ? [] : $addresses;
        // A name server that is down gives a PHP warning; here that only means: no address found.
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $found[] = $record['ipv6'];
            }
        }

        return $found;
    }
}

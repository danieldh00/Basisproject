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

    /** Checked right before a call: no address behind the name may be blocked. A name that does not resolve fails in the call itself. */
    public static function safeToCall(string $url): bool
    {
        if (! self::acceptable($url)) {
            return false;
        }
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }
        foreach (self::resolve($host) as $ip) {
            if (self::blocked($ip)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $addresses = gethostbynamel($host);
        $found = $addresses === false ? [] : $addresses;
        foreach (dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $found[] = $record['ipv6'];
            }
        }

        return $found;
    }
}

<?php

namespace App\Domains\Monitor\Client;

use App\Domains\Monitor\MonitorUrl;
use Carbon\CarbonImmutable;
use Closure;
use OpenSSLCertificate;
use Throwable;

/**
 * When the certificate of an https address expires (ADR 0072). Opens one TLS connection with full verification and
 * reads the certificate; nothing is sent. A handshake that fails (expired, untrusted) gives null: the normal check
 * already reports that as `tls_error`. Runs in the queue worker only, like every call of the monitor.
 */
final class SslExpiry
{
    /** @var (Closure(string, int): ?CarbonImmutable)|null Replaces the connection in tests. */
    public static ?Closure $reader = null;

    public static function of(string $url): ?CarbonImmutable
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return null;
        }
        $address = MonitorUrl::addresses($url)[0] ?? null;
        if ($address === null) {
            return null;
        }
        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? 443;

        return self::$reader !== null ? (self::$reader)($host, $port) : self::read($host, $address, $port);
    }

    private static function read(string $host, string $address, int $port): ?CarbonImmutable
    {
        try {
            $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
            $socket = @stream_socket_client('ssl://'.MonitorUrl::bracketed($address).':'.$port, $code, $message, 10, STREAM_CLIENT_CONNECT, $context);
            if ($socket === false) {
                return null;
            }
            $params = stream_context_get_params($socket);
            fclose($socket);
            $ssl = is_array($params['options']['ssl'] ?? null) ? $params['options']['ssl'] : [];
            $certificate = $ssl['peer_certificate'] ?? null;
            $info = $certificate instanceof OpenSSLCertificate ? openssl_x509_parse($certificate) : false;
            $until = is_array($info) ? ($info['validTo_time_t'] ?? null) : null;

            return is_int($until) ? CarbonImmutable::createFromTimestampUTC($until) : null;
        } catch (Throwable) {
            return null;
        }
    }
}

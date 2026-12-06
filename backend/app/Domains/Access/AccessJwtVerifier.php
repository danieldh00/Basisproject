<?php

namespace App\Domains\Access;

/**
 * Verifies a Cloudflare Access JWT (RS256) against the team's public certificates. No dependency:
 * Access publishes the keys as PEM certificates (`public_certs`), which openssl_verify accepts directly.
 */
final class AccessJwtVerifier
{
    /** Clock skew allowed on exp/nbf, in seconds. */
    private const int LEEWAY = 60;

    /**
     * @param  array<string, string>  $certificates  kid => PEM certificate
     */
    public function verify(string $jwt, array $certificates, string $teamDomain, string $audience, int $now): bool
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = self::decodeJson($headerB64);
        $payload = self::decodeJson($payloadB64);
        $signature = self::base64UrlDecode($signatureB64);
        if ($header === null || $payload === null || $signature === null) {
            return false;
        }

        // Only RS256: never let the token pick the algorithm (alg=none, HS256 with the public key).
        $kid = $header['kid'] ?? null;
        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($kid) || ! isset($certificates[$kid])) {
            return false;
        }
        if (openssl_verify($headerB64.'.'.$payloadB64, $signature, $certificates[$kid], OPENSSL_ALGO_SHA256) !== 1) {
            return false;
        }

        $aud = $payload['aud'] ?? null;
        $audiences = is_array($aud) ? $aud : [$aud];
        $exp = $payload['exp'] ?? null;
        $nbf = $payload['nbf'] ?? null;

        return in_array($audience, $audiences, true)
            && ($payload['iss'] ?? null) === 'https://'.$teamDomain
            && is_int($exp) && $exp + self::LEEWAY >= $now
            && (! is_int($nbf) || $nbf - self::LEEWAY <= $now);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private static function decodeJson(string $part): ?array
    {
        $json = self::base64UrlDecode($part);
        $data = $json === null ? null : json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    private static function base64UrlDecode(string $part): ?string
    {
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}

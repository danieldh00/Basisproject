<?php

namespace App\Domains\Github;

use SensitiveParameter;

/**
 * The short-lived JWT a GitHub App signs with its private key (RS256) to talk to GitHub as the app itself
 * (ADR 0021). Ten minutes is GitHub's maximum; iat is set a minute back against clock drift. No library:
 * PHP's openssl does the signing.
 */
final class GithubJwt
{
    /**
     * @throws GithubSyncFailed unauthorized when the stored key cannot sign
     */
    public static function make(string $clientId, #[SensitiveParameter] string $privateKey, ?int $now = null): string
    {
        $now ??= time();
        $segments = [
            self::encode(['alg' => 'RS256', 'typ' => 'JWT']),
            self::encode(['iat' => $now - 60, 'exp' => $now + 540, 'iss' => $clientId]),
        ];
        $key = openssl_pkey_get_private($privateKey);
        $signature = '';
        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256) || ! is_string($signature)) {
            throw new GithubSyncFailed(GithubSyncError::Unauthorized, 'private key cannot sign');
        }

        return implode('.', [...$segments, self::base64Url($signature)]);
    }

    /**
     * @param  array<string, int|string>  $data
     */
    private static function encode(array $data): string
    {
        return self::base64Url(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

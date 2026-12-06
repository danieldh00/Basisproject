<?php

namespace Tests\Feature\Domains\Access;

use Illuminate\Support\Facades\Cache;
use OpenSSLAsymmetricKey;
use RuntimeException;

/** Test RSA key, its certificate and a JWT builder for the Access tests. */
trait AccessTestKeys
{
    private const string TEAM = 'team.cloudflareaccess.com';

    private const string AUD = 'aud-tag-1';

    private static ?OpenSSLAsymmetricKey $key = null;

    private static string $cert = '';

    /** Call from setUp(): a valid Access configuration with one cached test certificate. */
    protected function setUpAccess(): void
    {
        if (self::$key === null) {
            [self::$key, self::$cert] = self::makeKeyAndCertificate();
        }
        config(['access.team_domain' => self::TEAM, 'access.aud' => self::AUD]);
        Cache::put('access:certs', ['kid-1' => self::$cert], 3600);
    }

    /**
     * @return array{OpenSSLAsymmetricKey, string}
     */
    private static function makeKeyAndCertificate(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('Could not create a test key.');
        }
        $csrKey = $key; // openssl_csr_new takes the key by reference
        $csr = openssl_csr_new(['commonName' => 'access-test'], $csrKey);
        $x509 = $csr instanceof \OpenSSLCertificateSigningRequest ? openssl_csr_sign($csr, null, $key, 1) : false;
        if (! $x509 instanceof \OpenSSLCertificate || ! openssl_x509_export($x509, $pem) || ! is_string($pem)) {
            throw new RuntimeException('Could not create a test certificate.');
        }

        return [$key, $pem];
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $header
     */
    private function jwt(array $claims = [], array $header = []): string
    {
        $enc = static fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
        $head = $enc($header + ['alg' => 'RS256', 'kid' => 'kid-1', 'typ' => 'JWT']);
        $body = $enc($claims + ['aud' => [self::AUD], 'iss' => 'https://'.self::TEAM, 'exp' => time() + 300, 'nbf' => time() - 10]);
        $this->assertNotNull(self::$key);
        openssl_sign($head.'.'.$body, $signature, self::$key, OPENSSL_ALGO_SHA256);
        $this->assertIsString($signature);

        return $head.'.'.$body.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}

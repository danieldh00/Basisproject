<?php

namespace Tests\Unit\Domains\Github;

use App\Domains\Github\GithubJwt;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use PHPUnit\Framework\TestCase;

final class GithubJwtTest extends TestCase
{
    public function test_the_jwt_is_rs256_with_the_claims_github_expects(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $this->assertIsString($pem);

        $jwt = GithubJwt::make('Iv1.abc', $pem, 1_700_000_000);
        $parts = explode('.', $jwt);
        $this->assertCount(3, $parts);
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], self::decode($parts[0]));
        $this->assertSame(['iat' => 1_699_999_940, 'exp' => 1_700_000_540, 'iss' => 'Iv1.abc'], self::decode($parts[1]));

        $signature = base64_decode(strtr($parts[2], '-_', '+/'), true);
        $this->assertIsString($signature);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        $public = $details['key'];
        $this->assertIsString($public);
        $this->assertSame(1, openssl_verify($parts[0].'.'.$parts[1], $signature, $public, OPENSSL_ALGO_SHA256));
    }

    public function test_an_invalid_key_is_unauthorized(): void
    {
        try {
            GithubJwt::make('Iv1.abc', 'geen-pem');
            $this->fail('expected GithubSyncFailed');
        } catch (GithubSyncFailed $e) {
            $this->assertSame(GithubSyncError::Unauthorized, $e->reason);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $segment): array
    {
        $json = base64_decode(strtr($segment, '-_', '+/'), true);
        self::assertIsString($json);
        $data = json_decode($json, true);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}

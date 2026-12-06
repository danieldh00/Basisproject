<?php

namespace Tests\Feature\Domains\Access;

use App\Domains\Access\AccessCertificates;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class RequireCloudflareAccessTest extends TestCase
{
    private const string TEAM = 'team.cloudflareaccess.com';

    private const string AUD = 'aud-tag-1';

    private static ?OpenSSLAsymmetricKey $key = null;

    private static string $cert = '';

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_valid_access_jwt_passes(): void
    {
        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => $this->jwt()])->assertOk();
    }

    public function test_request_without_jwt_is_denied(): void
    {
        $this->getJson('/api/status')->assertForbidden()->assertJson(['code' => 'access_denied']);
    }

    public function test_up_stays_reachable_for_container_healthchecks(): void
    {
        $this->get('/up')->assertOk();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function invalidTokens(): iterable
    {
        yield 'wrong audience' => [['aud' => ['other-app']], []];
        yield 'wrong issuer' => [['iss' => 'https://evil.cloudflareaccess.com'], []];
        yield 'expired' => [['exp' => time() - 3600], []];
        yield 'not yet valid' => [['nbf' => time() + 3600], []];
        yield 'unknown key' => [[], ['kid' => 'kid-unknown']];
        yield 'alg none' => [[], ['alg' => 'none']];
        yield 'alg HS256' => [[], ['alg' => 'HS256']];
        yield 'missing exp' => [['exp' => null], []];
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $header
     */
    #[DataProvider('invalidTokens')]
    public function test_invalid_tokens_are_denied(array $claims, array $header): void
    {
        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => $this->jwt($claims, $header)])->assertForbidden();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedTokens(): iterable
    {
        yield 'one part' => ['abc'];
        yield 'two parts' => ['abc.def'];
        yield 'four parts' => ['a.b.c.d'];
        yield 'invalid base64' => ['!!!.@@@.###'];
        yield 'header not json' => [rtrim(base64_encode('nope'), '=').'.e30.c2ln'];
    }

    #[DataProvider('malformedTokens')]
    public function test_malformed_tokens_are_denied(string $token): void
    {
        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => $token])->assertForbidden();
    }

    public function test_tampered_payload_is_denied(): void
    {
        [$head, , $sig] = explode('.', $this->jwt());
        $body = rtrim(strtr(base64_encode((string) json_encode(['aud' => [self::AUD], 'iss' => 'https://'.self::TEAM, 'exp' => time() + 9999])), '+/', '-_'), '=');

        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => "{$head}.{$body}.{$sig}"])->assertForbidden();
    }

    public function test_fails_closed_without_cached_keys(): void
    {
        Cache::forget('access:certs');

        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => $this->jwt()])
            ->assertStatus(503)->assertHeader('Retry-After', '60');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenConfigs(): iterable
    {
        yield 'only team domain' => [self::TEAM, ''];
        yield 'only aud' => ['', self::AUD];
        yield 'not an access domain' => ['example.com', self::AUD];
    }

    #[DataProvider('brokenConfigs')]
    public function test_half_or_malformed_config_fails_closed(string $team, string $aud): void
    {
        config(['access.team_domain' => $team, 'access.aud' => $aud]);

        $this->getJson('/api/status', ['Cf-Access-Jwt-Assertion' => $this->jwt()])->assertStatus(503);

        $command = $this->artisan('access:refresh-certs');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertFailed()->run();
    }

    public function test_team_domain_is_normalized(): void
    {
        putenv('CF_ACCESS_TEAM_DOMAIN=https://Team.cloudflareaccess.com/');
        try {
            $config = require base_path('config/access.php');
        } finally {
            putenv('CF_ACCESS_TEAM_DOMAIN');
        }

        $this->assertIsArray($config);
        $this->assertSame(self::TEAM, $config['team_domain']);
    }

    public function test_check_is_off_when_not_configured(): void
    {
        config(['access.team_domain' => '', 'access.aud' => '']);

        $this->getJson('/api/status')->assertOk();
    }

    public function test_refresh_command_stores_public_certs(): void
    {
        Cache::forget('access:certs');
        Http::fake(['team.cloudflareaccess.com/cdn-cgi/access/certs' => Http::response([
            'keys' => [],
            'public_certs' => [['kid' => 'kid-1', 'cert' => self::$cert], ['kid' => 'bad', 'cert' => 'not a cert']],
        ])]);

        $command = $this->artisan('access:refresh-certs');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
    }

    public function test_refresh_without_usable_certs_fails_and_keeps_the_old_keys(): void
    {
        Http::fake(['*' => Http::response(['public_certs' => []])]);

        $this->expectException(RuntimeException::class);

        try {
            app(AccessCertificates::class)->refresh(self::TEAM);
        } finally {
            $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
        }
    }

    public function test_refresh_command_logs_an_error_when_cloudflare_is_unreachable(): void
    {
        Http::fake(['*' => Http::response('', 502)]);
        $errors = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$errors): void {
            if ($event->level === 'error') {
                $errors[] = $event->message;
            }
        });

        $command = $this->artisan('access:refresh-certs');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertFailed()->run();

        $this->assertSame(['Access-sleutels ophalen mislukt'], $errors);
        $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
    }
}

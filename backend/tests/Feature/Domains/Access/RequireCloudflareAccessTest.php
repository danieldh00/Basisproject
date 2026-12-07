<?php

namespace Tests\Feature\Domains\Access;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Domains\Mcp\PassportTestKeys;
use Tests\TestCase;

final class RequireCloudflareAccessTest extends TestCase
{
    use AccessTestKeys;
    use PassportTestKeys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccess();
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

    public function test_mcp_machine_endpoints_bypass_access_but_authorize_does_not(): void
    {
        // claude.ai's servers have no Access session; these carry their own OAuth (ADR 0019).
        $this->setUpPassportKeys();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk();
        $this->postJson('/oauth/token', [])->assertStatus(400);
        $this->postJson('/oauth/register', [])->assertStatus(400);
        // The owner's browser: still behind Access.
        $this->get('/oauth/authorize')->assertForbidden()->assertJson(['code' => 'access_denied']);
        $this->getJson('/api/oauth/pending')->assertForbidden();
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

    public function test_request_without_jwt_is_denied_even_before_keys_are_cached(): void
    {
        Cache::forget('access:certs');

        $this->getJson('/api/status')->assertForbidden()->assertJsonPath('code', 'access_denied');
    }

    public function test_disabled_check_in_production_is_logged_once_per_ten_minutes(): void
    {
        config(['access.team_domain' => '', 'access.aud' => '']);
        $this->app->detectEnvironment(fn (): string => 'production');
        $errors = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$errors): void {
            if ($event->level === 'error') {
                $errors[] = $event->message;
            }
        });

        $this->getJson('/api/status')->assertOk();
        $this->getJson('/api/status')->assertOk();
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Cloudflare Access-controle staat uit', $errors[0]);

        $this->travel(11)->minutes();
        $this->getJson('/api/status')->assertOk();
        $this->assertCount(2, $errors);
    }
}

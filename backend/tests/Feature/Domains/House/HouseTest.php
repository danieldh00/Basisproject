<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HomeAssistantSocket;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseListener;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseState;
use App\Domains\House\HouseWatch;
use App\Domains\Monitor\MonitorUrl;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Live house page (ADR 0077): who may see it, that the token never comes back or moves to another host, which site may
 * embed the page, and when the listener calls Home Assistant.
 */
final class HouseTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'test-token-test-token-test-token-Ab12';

    protected function setUp(): void
    {
        parent::setUp();
        MonitorUrl::$resolver = static fn (string $host): array => ['203.0.113.10'];
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        Http::preventStrayRequests();
        // Without a list of devices the listener reads only the chosen sensor.
        HomeAssistantSocket::$opener = static fn (): bool => false;
    }

    protected function tearDown(): void
    {
        MonitorUrl::$resolver = null;
        HomeAssistantSocket::$opener = null;
        parent::tearDown();
    }

    public function test_only_the_owner_with_2fa_reaches_the_house(): void
    {
        $this->getJson('/api/house/live')->assertUnauthorized();
        $this->getJson('/api/house/connection')->assertUnauthorized();
        $this->putJson('/api/house/connection', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        $this->getJson('/api/house/live')->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/house/live')->assertForbidden();
    }

    public function test_saving_needs_a_password_confirmation(): void
    {
        $this->owner();
        $this->putJson('/api/house/connection', $this->input())->assertStatus(423);
        $this->deleteJson('/api/house/connection')->assertStatus(423);
    }

    public function test_the_token_is_encrypted_and_never_returned(): void
    {
        $this->confirmedOwner();
        $answer = $this->putJson('/api/house/connection', $this->input(['base_url' => 'https://Home.example.com/']))
            ->assertOk()
            ->assertJsonPath('data.base_url', 'https://home.example.com')
            ->assertJsonPath('data.token_hint', 'Ab12')
            ->assertJsonPath('data.checked_at', null);

        $this->assertStringNotContainsString(self::TOKEN, (string) $answer->getContent());
        $this->assertStringNotContainsString(self::TOKEN, (string) $this->getJson('/api/house/connection')->getContent());
        $stored = DB::table('house_connections')->value('token');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString(self::TOKEN, $stored);
        $this->assertDatabaseHas('audit_log', ['event' => 'house.connection_saved']);
    }

    public function test_a_stored_token_stays_for_the_same_address_only(): void
    {
        $this->confirmedOwner();
        $this->putJson('/api/house/connection', $this->input())->assertOk();

        $this->putJson('/api/house/connection', $this->input(['token' => '', 'entity_id' => 'sensor.other']))->assertOk();
        $this->assertSame(self::TOKEN, HouseConnection::query()->sole()->token);
        $this->assertSame('sensor.other', HouseConnection::query()->sole()->entity_id);

        $this->putJson('/api/house/connection', $this->input(['token' => '', 'base_url' => 'https://elsewhere.example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    /** The kept days (ADR 0082) cannot be read again; everything else belongs to the old connection. */
    #[DataProvider('connectionChanges')]
    public function test_the_kept_days_survive_a_change_of_the_connection(string $method): void
    {
        $this->confirmedOwner();
        $this->putJson('/api/house/connection', $this->input())->assertOk();
        HouseReading::store('log:2026-12-01', ['weather' => [], 'lamps' => [], 'persons' => []]);
        HouseReading::store('log:2026-12-02', ['weather' => [], 'lamps' => [], 'persons' => []]);
        HouseReading::failed('log:2026-12-02', 'unauthorized');
        HouseReading::failed('log:2026-12-03', 'unauthorized');
        HouseReading::store(HouseReading::DEVICES, []);
        HouseReading::store(HouseReading::STATES, []);
        HouseReading::store(HouseReading::FORECAST, []);
        HouseReading::store('day:2026-12-01', []);

        $this->json($method, '/api/house/connection', $method === 'PUT' ? $this->input(['token' => str_repeat('b', 40)]) : [])->assertOk();

        $this->assertSame(['log:2026-12-01', 'log:2026-12-02'], HouseReading::query()->orderBy('key')->pluck('key')->all());
        $this->assertSame(['weather' => [], 'lamps' => [], 'persons' => []], HouseReading::named('log:2026-12-01')?->content);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function connectionChanges(): array
    {
        return ['saved again' => ['PUT'], 'removed' => ['DELETE']];
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('refusedInput')]
    public function test_refuses_unsafe_input(array $change, string $field): void
    {
        $this->confirmedOwner();
        $this->putJson('/api/house/connection', $this->input($change))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('house_connections', 0);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function refusedInput(): array
    {
        return [
            'plain http' => [['base_url' => 'http://home.example.com'], 'base_url'],
            'with a path' => [['base_url' => 'https://home.example.com/lovelace'], 'base_url'],
            'second source in the header' => [['base_url' => 'https://home.example.com https://evil.example'], 'base_url'],
            'wildcard' => [['base_url' => 'https://*.example.com'], 'base_url'],
            'loopback' => [['base_url' => 'https://127.0.0.1'], 'base_url'],
            'path in the sensor' => [['entity_id' => 'sensor.a/../../config'], 'entity_id'],
            'line break in the token' => [['token' => str_repeat('a', 40)."\nX-Evil: 1"], 'token'],
        ];
    }

    public function test_the_frame_rule_names_only_the_connected_address(): void
    {
        $this->get('/api/house/frame')->assertNoContent()->assertHeader('X-House-Frame-Ancestors', "'none'");
        $this->connection();
        $this->get('/api/house/frame')->assertNoContent()->assertHeader('X-House-Frame-Ancestors', 'https://home.example.com');
    }

    public function test_the_listener_reads_only_while_someone_watches(): void
    {
        Http::fake(['https://home.example.com/*' => Http::response($this->entity())]);
        $this->connection();
        $listener = $this->app->make(HouseListener::class);

        $listener->round();
        Http::assertNothingSent();

        $this->owner();
        $this->getJson('/api/house/live')->assertOk()->assertJsonPath('data.live', false)->assertJsonPath('data.value', null);
        $listener->round();
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://home.example.com/api/states/sensor.example'
            && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN));
        $this->getJson('/api/house/live')->assertOk()
            ->assertJsonPath('data.live', true)
            ->assertJsonPath('data.value.state', '412.5')
            ->assertJsonPath('data.value.unit', 'W')
            ->assertJsonPath('data.value.changed_at', '2026-12-22T09:00:00Z');

        // The page is closed: after a while nothing is called any more, and the old value is not live.
        $this->travel(2)->minutes();
        $listener->round();
        Http::assertSentCount(1);
        $this->getJson('/api/house/live')->assertOk()->assertJsonPath('data.live', false)->assertJsonPath('data.value.state', '412.5');
    }

    /**
     * @param  array<string, string>|string  $body
     */
    #[DataProvider('failures')]
    public function test_a_failure_becomes_a_code_and_waits(int $status, array|string $body, string $code, int $wait): void
    {
        // The clock stands still, otherwise a new second during the test ends the wait early.
        $this->freezeSecond();
        Http::fake(['https://home.example.com/*' => Http::response($body, $status, ['Location' => 'https://evil.example/'])]);
        $this->connection();
        $listener = $this->app->make(HouseListener::class);
        HouseWatch::touch();
        $listener->round();
        $this->assertSame($code, HouseConnection::query()->sole()->error);
        $this->assertSame(0, HouseState::query()->count());

        $this->travel($wait - 1)->seconds();
        HouseWatch::touch();
        $listener->round();
        Http::assertSentCount(1);
        $this->travel(2)->seconds();
        HouseWatch::touch();
        $listener->round();
        Http::assertSentCount(2);
    }

    /**
     * @return array<string, array{int, array<string, string>|string, string, int}>
     */
    public static function failures(): array
    {
        return [
            'refused token' => [401, [], 'unauthorized', 300],
            'unknown sensor' => [404, [], 'entity_missing', 10],
            'redirect is not followed' => [302, '', 'unreachable', 10],
            'server error' => [502, '', 'unreachable', 10],
            'another entity' => [200, ['entity_id' => 'sensor.other', 'state' => '1', 'last_changed' => '2026-12-22T09:00:00Z'], 'invalid_response', 10],
            'html' => [200, '<html>', 'invalid_response', 10],
        ];
    }

    public function test_removing_forgets_the_token_and_the_value(): void
    {
        Http::fake(['https://home.example.com/*' => Http::response($this->entity())]);
        $this->connection();
        HouseWatch::touch();
        $this->app->make(HouseListener::class)->round();
        $this->confirmedOwner();
        $this->deleteJson('/api/house/connection')->assertOk()->assertJsonPath('data', null);
        $this->assertDatabaseCount('house_connections', 0);
        $this->assertDatabaseCount('house_states', 0);
        $this->getJson('/api/house/live')->assertOk()->assertJsonPath('data.connected', false);
    }

    public function test_the_command_ends_after_its_rounds(): void
    {
        Sleep::fake();
        $this->assertSame(0, Artisan::call('house:listen', ['--rounds' => 3]));
        // Two seconds each, in short naps.
        Sleep::assertSleptTimes(3 * 8);
    }

    private function owner(): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        return $user;
    }

    private function confirmedOwner(): void
    {
        $this->owner();
        $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function connection(): void
    {
        HouseConnection::query()->create(['base_url' => 'https://home.example.com', 'entity_id' => 'sensor.example', 'token' => self::TOKEN, 'token_hint' => 'Ab12']);
    }

    /**
     * @param  array<string, string>  $change
     * @return array<string, string>
     */
    private function input(array $change = []): array
    {
        return [...['base_url' => 'https://home.example.com', 'entity_id' => 'sensor.example', 'token' => self::TOKEN], ...$change];
    }

    /**
     * @return array<string, mixed>
     */
    private function entity(): array
    {
        return ['entity_id' => 'sensor.example', 'state' => '412.5', 'last_changed' => '2026-12-22T09:00:00.123456+00:00', 'attributes' => ['friendly_name' => 'Example power', 'unit_of_measurement' => 'W']];
    }
}

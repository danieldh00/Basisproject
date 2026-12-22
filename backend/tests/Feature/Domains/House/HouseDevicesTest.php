<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HomeAssistantSocket;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseDevices;
use App\Domains\House\HouseListener;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use App\Domains\Monitor\MonitorUrl;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Devices, power and weather of the live house (ADR 0079): only entities in the device file leave the server, history
 * is fetched by the listener on request, and an old value is never called live.
 */
final class HouseDevicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MonitorUrl::$resolver = static fn (string $host): array => ['203.0.113.10'];
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        MonitorUrl::$resolver = null;
        HomeAssistantSocket::$opener = null;
        HomeAssistantSocket::$key = null;
        parent::tearDown();
    }

    public function test_only_the_owner_with_2fa_reaches_the_devices(): void
    {
        foreach (['devices', 'states', 'history?device=lamp'] as $path) {
            $this->getJson('/api/house/'.$path)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        foreach (['devices', 'states', 'history?device=lamp'] as $path) {
            $this->getJson('/api/house/'.$path)->assertForbidden();
        }
        $this->putJson('/api/house/devices', ['devices' => self::file()])->assertForbidden();
    }

    public function test_a_device_file_is_stored_encrypted_replaced_and_removed(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->putJson('/api/house/devices', ['devices' => self::file()])->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->getJson('/api/house/devices')->assertOk()->assertExactJson(['data' => null]);

        $this->putJson('/api/house/devices', ['devices' => self::file()])->assertOk();
        HouseReading::store(HouseReading::STATES, []);
        $this->putJson('/api/house/devices', ['devices' => self::file()])->assertOk()->assertJsonPath('data.devices.devices.0.id', 'lamp');
        // Readings of the old list are gone with it.
        $this->assertDatabaseCount('house_readings', 0);
        $this->assertDatabaseCount('house_devices', 1);
        $stored = DB::table('house_devices')->value('content');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('light.example', $stored);
        $this->assertDatabaseHas('audit_log', ['event' => 'house.devices_saved']);

        $this->deleteJson('/api/house/devices')->assertOk()->assertExactJson(['data' => null]);
        $this->assertDatabaseCount('house_devices', 0);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('badFiles')]
    public function test_a_broken_device_file_is_refused(array $change): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson('/api/house/devices', ['devices' => [...self::file(), ...$change]])->assertUnprocessable();
        $this->assertDatabaseCount('house_devices', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function badFiles(): array
    {
        return [
            'other version' => [['version' => 2]],
            'unknown part' => [['token' => 'x']],
            'entity of another kind' => [['devices' => [['id' => 'door', 'entities' => ['state' => 'lock.front']]]]],
            'path instead of an entity' => [['devices' => [['id' => 'x', 'entities' => ['state' => 'sensor.a/../b']]]]],
            'same id twice' => [['devices' => [['id' => 'x', 'entities' => ['state' => 'sensor.a']], ['id' => 'x', 'entities' => ['state' => 'sensor.b']]]]],
        ];
    }

    public function test_only_entities_and_fields_of_the_file_are_kept(): void
    {
        $this->connect();
        Http::fake([
            '*/api/states' => Http::response([
                self::state('light.example', 'on', ['brightness' => 128, 'rgb_color' => [255, 180, 90], 'friendly_name' => 'Lamp', 'secret_note' => 'x']),
                self::state('person.someone', 'Office', ['latitude' => 52.1, 'longitude' => 5.1]),
                self::state('sensor.private', '42'),
                self::state('sensor.example_power', '55.5', ['unit_of_measurement' => 'W']),
            ]),
            '*/api/services/weather/get_forecasts?return_response' => Http::response(['service_response' => ['weather.example' => ['forecast' => [
                ['datetime' => '2026-12-22T12:00:00+00:00', 'condition' => 'rainy', 'temperature' => 6.5, 'precipitation' => 0.4, 'dew_point' => 5],
            ]]]]),
        ]);
        $this->getJson('/api/house/states')->assertOk()->assertJsonPath('data.live', false);
        $this->app->make(HouseListener::class)->round();

        $answer = $this->getJson('/api/house/states')->assertOk()
            ->assertJsonPath('data.live', true)
            ->assertJsonPath('data.forecast.hours.0.condition', 'rainy')
            ->assertJsonMissingPath('data.forecast.hours.0.dew_point');
        $states = $answer->json('data.states');
        $this->assertIsArray($states);
        $this->assertEqualsCanonicalizing(['light.example', 'person.someone', 'sensor.example_power'], array_keys($states));
        $this->assertSame(['brightness' => 128, 'rgb_color' => [255, 180, 90]], data_get($states, ['light.example', 'attributes']));
        $this->assertSame('not_home', data_get($states, ['person.someone', 'state']));
        $this->assertStringNotContainsString('52.1', (string) $answer->getContent());

        // A minute without a successful read: still shown, no longer live.
        $this->travel(1)->minutes();
        $this->getJson('/api/house/states')->assertOk()->assertJsonPath('data.live', false);
    }

    public function test_the_forecast_is_asked_once_a_quarter_and_an_old_one_stays_with_its_age(): void
    {
        $this->connect();
        Http::fake(['*/api/states' => Http::response([]), '*/api/services/*' => Http::sequence()
            ->push(['service_response' => ['weather.example' => ['forecast' => [['datetime' => '2026-12-22T12:00:00+00:00', 'temperature' => 6]]]]])
            ->push('', 500)]);
        $listener = $this->app->make(HouseListener::class);
        HouseWatch::touch();
        $listener->round();
        $listener->round();
        $asked = static fn (): int => Http::recorded(static fn (Request $r): bool => str_contains($r->url(), 'get_forecasts'))->count();
        $this->assertSame(1, $asked());

        $this->travel(16)->minutes();
        HouseWatch::touch();
        $listener->round();
        $this->assertSame(2, $asked());
        $this->getJson('/api/house/states')->assertOk()->assertJsonPath('data.live', true)
            ->assertJsonPath('data.forecast.failed', true)->assertJsonPath('data.forecast.hours.0.temperature', 6);
    }

    public function test_history_is_fetched_once_and_a_finished_day_is_kept(): void
    {
        $this->travelTo('2026-12-22T12:00:00Z');
        $this->connect();
        Http::fake(['*/api/states' => Http::response([]), '*/api/services/*' => Http::response('', 500)]);
        $asked = $this->homeAssistant([
            ['type' => 'auth_required'],
            ['type' => 'auth_ok'],
            ['id' => 1, 'type' => 'result', 'success' => true, 'result' => ['sensor.example_energy' => [['start' => 1797807600000, 'end' => 1797811200000, 'change' => 0.25, 'mean' => null]]]],
        ]);

        $url = '/api/house/history?period=day&date=2026-12-21';
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.start', '2026-12-20T23:00:00Z');
        $listener = $this->app->make(HouseListener::class);
        $listener->round();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.series', ['sensor.grid_in' => [], 'sensor.outdoor' => [], 'sensor.example_energy' => [['start' => 1797807600, 'change' => 0.25, 'mean' => null, 'min' => null, 'max' => null]]]);
        $this->assertDatabaseMissing('house_readings', ['key' => 'day:2026-12-21', 'fetched_at' => null]);
        $this->assertSame(0, HouseReading::query()->whereNotNull('wanted_at')->count());

        $question = $asked();
        $this->assertStringContainsString('"access_token":"test-token"', $question);
        $this->assertStringContainsString('"start_time":"2026-12-21T00:00:00+01:00","end_time":"2026-12-21T23:59:59+01:00"', $question);
        $this->assertStringContainsString('"period":"hour"', $question);
    }

    public function test_a_failed_history_says_so_and_waits(): void
    {
        $this->connect();
        Http::fake(['*/api/states' => Http::response([]), '*/api/services/*' => Http::response('', 500)]);
        $asked = $this->homeAssistant([['type' => 'auth_required'], ['type' => 'auth_invalid']]);
        $this->getJson('/api/house/history?device=lamp')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->app->make(HouseListener::class)->round();
        $this->getJson('/api/house/history?device=lamp')->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame(0, HouseReading::query()->whereNotNull('wanted_at')->count());
        $this->assertStringContainsString('"type":"auth"', $asked());
        // The live values do not suffer from it.
        $this->getJson('/api/house/states')->assertOk()->assertJsonPath('data.live', true);
    }

    public function test_a_connection_that_hangs_up_is_a_failure_not_a_crash(): void
    {
        $this->connect();
        Http::fake(['*/api/states' => Http::response([]), '*/api/services/*' => Http::response('', 500)]);
        // Nobody keeps the other end, so it closes.
        $this->homeAssistant([['type' => 'auth_required']]);
        $this->getJson('/api/house/history?device=lamp')->assertOk();
        $this->app->make(HouseListener::class)->round();
        $this->assertSame('unreachable', HouseReading::query()->where('key', 'device:lamp')->value('error'));
    }

    #[DataProvider('badQuestions')]
    public function test_a_wrong_history_question_is_refused(string $query, int $status): void
    {
        $this->travelTo('2026-12-22T12:00:00Z');
        $this->connect();
        $this->getJson('/api/house/history?'.$query)->assertStatus($status);
        $this->assertDatabaseCount('house_readings', 0);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function badQuestions(): array
    {
        return [
            'nothing' => ['', 422],
            'unknown period' => ['period=decade&date=2026-12-01', 422],
            'tomorrow' => ['period=day&date=2026-12-23', 422],
            'no date' => ['period=day', 422],
            'strange device' => ['device=../x', 422],
            'both' => ['device=lamp&period=day&date=2026-12-01', 422],
            'unknown device' => ['device=toaster', 404],
        ];
    }

    private function connect(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        HouseConnection::query()->create(['base_url' => 'https://home.example.com', 'entity_id' => 'sensor.example_power', 'token' => 'test-token', 'token_hint' => 'oken']);
        HouseDevices::query()->create(['content' => self::file()]);
    }

    /**
     * Plays Home Assistant on the other end of a socket pair. Returns what the client sent, unmasked.
     *
     * @param  list<array<string, mixed>>  $answers
     * @return \Closure(): string
     */
    private function homeAssistant(array $answers): \Closure
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $this->assertIsArray($pair);
        [$client, $server] = $pair;
        HomeAssistantSocket::$opener = static fn () => $client;
        HomeAssistantSocket::$key = 'dGhlIHNhbXBsZSBub25jZQ==';
        fwrite($server, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=\r\n\r\n");
        // A ping in between, and the last answer in two pieces.
        fwrite($server, "\x89\x02hi");
        foreach ($answers as $i => $answer) {
            $json = (string) json_encode($answer);
            if ($i < count($answers) - 1) {
                fwrite($server, "\x81".self::frameSize($json).$json);

                continue;
            }
            fwrite($server, "\x01".self::frameSize(substr($json, 0, 10)).substr($json, 0, 10)."\x80".self::frameSize(substr($json, 10)).substr($json, 10));
        }

        return static function () use ($server): string {
            stream_set_blocking($server, false);
            $raw = (string) stream_get_contents($server);
            $raw = substr($raw, (int) strpos($raw, "\r\n\r\n") + 4);
            $text = '';
            while (strlen($raw) > 6) {
                $length = ord($raw[1]) & 0x7F;
                $head = 2;
                if ($length === 126) {
                    $size = unpack('n', substr($raw, 2, 2));
                    $length = is_array($size) && is_int($size[1]) ? $size[1] : 0;
                    $head = 4;
                }
                $text .= substr($raw, $head + 4, $length) ^ str_pad('', $length, substr($raw, $head, 4));
                $raw = substr($raw, $head + 4 + $length);
            }

            return $text;
        };
    }

    private static function frameSize(string $body): string
    {
        return strlen($body) < 126 ? chr(strlen($body)) : chr(126).pack('n', strlen($body));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function state(string $id, string $state, array $attributes = []): array
    {
        return ['entity_id' => $id, 'state' => $state, 'last_changed' => '2026-12-22T09:00:00+00:00', 'last_reported' => '2026-12-22T09:05:00+00:00', 'attributes' => $attributes];
    }

    /**
     * @return array<string, mixed>
     */
    private static function file(): array
    {
        return [
            'version' => 1,
            'energy' => ['power' => 'sensor.grid_power', 'imported' => 'sensor.grid_in'],
            'weather' => ['entity' => 'weather.example', 'outdoor' => 'sensor.outdoor'],
            'persons' => [['name' => 'Someone', 'entity' => 'person.someone']],
            'devices' => [['id' => 'lamp', 'at' => [1.5, 2, 0.8], 'entities' => ['state' => 'light.example', 'power' => 'sensor.example_power', 'energy' => 'sensor.example_energy']]],
        ];
    }
}

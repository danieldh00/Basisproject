<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HomeAssistantSocket;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseDay;
use App\Domains\House\HouseDayLog;
use App\Domains\House\HouseListener;
use App\Domains\House\HouseReading;
use App\Domains\Monitor\MonitorUrl;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The weather and the lamps of a past day (ADR 0082): fetched on request, and kept for good before Home Assistant forgets them.
 */
final class HouseDayTest extends TestCase
{
    use RefreshDatabase;

    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        MonitorUrl::$resolver = static fn (string $host): array => ['203.0.113.10'];
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        Http::preventStrayRequests();
        $this->travelTo('2026-12-22T12:00:00Z');
    }

    protected function tearDown(): void
    {
        array_map(fclose(...), $this->servers);
        MonitorUrl::$resolver = null;
        HomeAssistantSocket::$opener = null;
        HomeAssistantSocket::$key = null;
        parent::tearDown();
    }

    public function test_only_the_owner_reaches_a_day_and_only_with_a_house(): void
    {
        $url = '/api/house/day?date=2026-12-21';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        $this->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->getJson($url)->assertNotFound();
    }

    #[DataProvider('badDates')]
    public function test_a_wrong_date_is_refused(string $query): void
    {
        $this->connect();
        $this->getJson('/api/house/day'.$query)->assertUnprocessable();
        $this->assertDatabaseCount('house_readings', 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badDates(): array
    {
        return ['none' => [''], 'tomorrow' => ['?date=2026-12-23'], 'not a day' => ['?date=2026-02-30'], 'long ago' => ['?date=1990-01-01'], 'text' => ['?date=log:x']];
    }

    public function test_a_day_is_fetched_on_request_and_kept_for_good(): void
    {
        $this->connect();
        $this->plays();
        $url = '/api/house/day?date=2026-12-21';
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.weather', []);
        $this->app->make(HouseListener::class)->round();

        $start = HouseDay::on('2026-12-21')->start->getTimestamp();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ready')
            // The first row is the state at the start of the day, even when it was set the evening before.
            ->assertJsonPath('data.weather', [
                ['at' => $start, 'condition' => 'rainy', 'temperature' => 6.5, 'wind' => 11],
                ['at' => $start + 7200, 'condition' => 'cloudy', 'temperature' => 7],
            ])
            ->assertJsonPath('data.lamps', ['light.example' => [[$start, false, null, null, null], [$start + 60, true, 128, null, [255, 0, 9]]]]);
        $this->assertSame(1, $this->calls);

        $this->travel(400)->days();
        $this->getJson($url)->assertJsonPath('data.status', 'ready');
        $this->app->make(HouseListener::class)->round();
        $this->assertDatabaseHas('house_readings', ['key' => 'log:2026-12-21', 'wanted_at' => null]);
    }

    public function test_a_failure_says_so(): void
    {
        $this->connect();
        $this->getJson('/api/house/day?date=2026-12-21')->assertJsonPath('data.status', 'pending');
        $this->app->make(HouseListener::class)->round();
        $this->getJson('/api/house/day?date=2026-12-21')->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.weather', []);
    }

    public function test_finished_days_are_kept_while_nobody_looks(): void
    {
        $this->connect();
        $this->plays();
        $listener = $this->app->make(HouseListener::class);
        foreach (range(1, 12) as $round) {
            $listener->round();
            // A second look right after does nothing.
            $listener->round();
            $this->travel(11)->minutes();
        }
        $this->assertSame(9, $this->calls);
        $this->assertDatabaseHas('house_readings', ['key' => 'log:2026-12-13', 'error' => null]);
        $this->assertDatabaseHas('house_readings', ['key' => 'log:2026-12-21', 'error' => null]);
        $this->assertDatabaseMissing('house_readings', ['key' => 'log:2026-12-22']);
        Http::assertNothingSent();
    }

    public function test_an_unknown_lamp_is_not_called_off(): void
    {
        $day = HouseDay::on('2026-12-21');
        $this->assertSame([], HouseDayLog::lamp([['s' => 'unavailable', 'a' => [], 'lu' => $day->start->getTimestamp()]], $day));
        $this->assertSame([], HouseDayLog::weather('nonsense', $day));
    }

    private function connect(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        HouseConnection::query()->create(['base_url' => 'https://home.example.com', 'entity_id' => 'sensor.example_power', 'token' => 'test-token', 'token_hint' => 'oken']);
        HomeAssistantSocket::$opener = static fn (): bool => false;
        Http::fake(['*/api/states' => Http::response([]), '*/api/services/*' => Http::response('', 500)]);
        HouseReading::store(HouseReading::DEVICES, [
            'version' => 1,
            'energy' => ['power' => 'sensor.grid_power'],
            'weather' => ['entity' => 'weather.example', 'outdoor' => null],
            'persons' => [],
            'devices' => [
                ['id' => 'lamp', 'name' => 'Lamp', 'kind' => 'lamp', 'area' => null, 'entities' => ['state' => 'light.example']],
                ['id' => 'fridge', 'name' => 'Koelkast', 'kind' => 'fridge', 'area' => null, 'entities' => ['state' => 'switch.fridge']],
            ],
        ]);
    }

    /** Home Assistant that answers every question with the same recorded day. */
    private function plays(): void
    {
        HomeAssistantSocket::$key = base64_encode('the sample nonce');
        HomeAssistantSocket::$opener = function () {
            $this->calls++;
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
            $this->assertIsArray($pair);
            [$client, $server] = $pair;
            $this->servers[] = $server;
            $start = HouseDay::on('2026-12-21')->start->getTimestamp();
            fwrite($server, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=\r\n\r\n");
            foreach ([
                ['type' => 'auth_required'],
                ['type' => 'auth_ok'],
                ['id' => 1, 'type' => 'result', 'success' => true, 'result' => [
                    'weather.example' => [
                        ['s' => 'rainy', 'a' => ['temperature' => 6.5, 'wind_speed' => 11, 'friendly_name' => 'Home'], 'lu' => $start - 900.5],
                        ['s' => 'rainy', 'a' => ['temperature' => 6.5, 'wind_speed' => 11], 'lu' => $start + 60],
                        ['s' => 'unavailable', 'a' => [], 'lu' => $start + 3600],
                        ['s' => 'cloudy', 'a' => ['temperature' => 7], 'lu' => $start + 7200],
                    ],
                    'light.example' => [
                        ['s' => 'off', 'a' => [], 'lu' => $start - 900],
                        ['s' => 'on', 'a' => ['brightness' => 128, 'rgb_color' => [255, 0, 9]], 'lu' => $start + 60],
                    ],
                    'switch.fridge' => [['s' => 'on', 'a' => [], 'lu' => $start]],
                ]],
            ] as $answer) {
                $json = (string) json_encode($answer);
                fwrite($server, "\x81".(strlen($json) < 126 ? chr(strlen($json)) : chr(126).pack('n', strlen($json))).$json);
            }

            return $client;
        };
    }

    /** @var list<resource> kept open, or the other end sees a closed line */
    private array $servers = [];
}

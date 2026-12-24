<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HomeAssistantSocket;
use App\Domains\House\HouseCommand;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseListener;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use App\Domains\Monitor\MonitorUrl;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Switching from the live house (ADR 0081): only allowed devices and actions, dangerous ones after a yes, and "done" only
 * when Home Assistant reports the new state.
 */
final class HouseCommandsTest extends TestCase
{
    use RefreshDatabase;

    /** What the invented Home Assistant says about its devices now. */
    private string $lamp = 'off';

    protected function setUp(): void
    {
        parent::setUp();
        MonitorUrl::$resolver = static fn (string $host): array => ['203.0.113.10'];
        HomeAssistantSocket::$opener = static fn (): bool => false;
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        MonitorUrl::$resolver = null;
        HomeAssistantSocket::$opener = null;
        parent::tearDown();
    }

    public function test_only_the_owner_with_2fa_can_switch_or_move(): void
    {
        $this->postJson('/api/house/commands')->assertUnauthorized();
        $this->putJson('/api/house/layout/lamp')->assertUnauthorized();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        $this->postJson('/api/house/commands')->assertForbidden();
        $this->putJson('/api/house/layout/lamp')->assertForbidden();
    }

    public function test_a_command_is_done_only_when_home_assistant_reports_the_new_state(): void
    {
        $this->travelTo('2026-12-22T12:00:00Z');
        $this->home();
        $this->command('lamp', 'power', true)->assertAccepted()->assertJsonPath('data.status', 'waiting');
        $this->assertStringNotContainsString('light.example', implode('', DB::table('house_commands')->pluck('content')->map(static fn (mixed $c): string => is_string($c) ? $c : '')->all()));

        $this->listen();
        Http::assertSent(static fn (Request $r): bool => $r->method() === 'POST' && $r->url() === 'https://home.example.com/api/services/light/turn_on' && $r->data() === ['entity_id' => 'light.example']);
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.0.status', 'sent')->assertJsonPath('data.states', static fn (mixed $s): bool => data_get($s, ['light.example', 'state']) === 'off');

        $this->lamp = 'on';
        $this->listen();
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.0.status', 'done')->assertJsonPath('data.states', static fn (mixed $s): bool => data_get($s, ['light.example', 'state']) === 'on');
        $this->assertSame(1, $this->calls());
        $this->assertDatabaseHas('audit_log', ['event' => 'house.command']);
    }

    public function test_a_command_that_is_not_confirmed_or_comes_too_late_fails(): void
    {
        $this->travelTo('2026-12-22T12:00:00Z');
        $this->home();
        $this->command('lamp', 'power', true)->assertAccepted();
        $this->listen();
        $this->travel(16)->seconds();
        $this->listen();
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.0.status', 'failed')->assertJsonPath('data.commands.0.error', 'not_confirmed');

        $this->command('lamp', 'brightness', 40)->assertAccepted();
        $this->travel(11)->seconds();
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.1.error', 'expired');
        $this->listen();
        $this->assertSame(1, $this->calls());
    }

    /**
     * @param  int|null  $status  null for no answer at all
     */
    #[DataProvider('answers')]
    public function test_a_failing_call_is_told_as_it_is(?int $status, string $expected, ?string $error): void
    {
        $this->home($status);
        $this->command('lamp', 'power', true)->assertAccepted();
        $this->listen();
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.0.status', $expected)->assertJsonPath('data.commands.0.error', $error);
        $this->assertSame($status === 401 ? 'unauthorized' : null, HouseConnection::query()->value('error'));
    }

    /**
     * @return array<string, array{int|null, string, string|null}>
     */
    public static function answers(): array
    {
        return [
            'refused' => [400, 'failed', 'refused'],
            'device fails' => [500, 'failed', 'refused'],
            'token' => [401, 'failed', 'unauthorized'],
            // It may have worked: the next states decide.
            'no answer' => [null, 'sent', null],
        ];
    }

    public function test_a_dangerous_device_needs_a_yes_and_a_script_is_done_when_it_started(): void
    {
        $this->home();
        $this->command('fryer', 'power', true)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->command('fryer', 'power', true, true)->assertAccepted();
        // An automation or script has to be picked on the page first.
        $this->command('x-1', 'run', true, true)->assertNotFound();
        $this->putJson('/api/house/layout/x-1', ['shown' => true])->assertOk();
        $this->command('x-1', 'run', true)->assertUnprocessable();
        $this->command('x-1', 'run', true, true)->assertAccepted();
        $this->listen();
        Http::assertSent(static fn (Request $r): bool => $r->url() === 'https://home.example.com/api/services/switch/turn_on');
        $this->getJson('/api/house/states')->assertJsonPath('data.commands.1.status', 'done');
    }

    #[DataProvider('refused')]
    public function test_what_a_device_cannot_or_may_not_do_never_leaves_the_server(string $device, string $action, mixed $value, int $status): void
    {
        $this->home();
        $this->command($device, $action, $value, true)->assertStatus($status);
        $this->assertSame(0, HouseCommand::query()->count());
    }

    /**
     * @return array<string, array{string, string, mixed, int}>
     */
    public static function refused(): array
    {
        return [
            'measured only' => ['fridge', 'power', false, 404],
            'unknown device' => ['toaster', 'power', true, 404],
            'entity id instead of a device' => ['light.example', 'power', true, 422],
            'unknown action' => ['lamp', 'delete', true, 422],
            'text instead of on or off' => ['lamp', 'power', 'on', 422],
            'too bright' => ['lamp', 'brightness', 101, 422],
            'no colour lamp' => ['lamp', 'colour', [255, 0, 0], 422],
            'too warm white' => ['lamp', 'warmth', 1000, 422],
            'too hot' => ['heating', 'temperature', 40, 422],
            'unknown mode' => ['heating', 'mode', 'cool', 422],
            'unavailable' => ['attic', 'power', true, 422],
            'nested value' => ['lamp', 'colour', [[1], [2], [3]], 422],
        ];
    }

    public function test_old_states_are_no_ground_for_switching(): void
    {
        $this->home();
        $this->travel(20)->seconds();
        $this->command('lamp', 'power', true)->assertUnprocessable()->assertJsonValidationErrors('device');
    }

    public function test_the_last_wish_replaces_an_older_one(): void
    {
        $this->home();
        $this->command('lamp', 'brightness', 20)->assertAccepted();
        $this->command('lamp', 'brightness', 60)->assertAccepted();
        $this->command('heating', 'temperature', 19.5)->assertAccepted();
        $this->listen();
        Http::assertSent(static fn (Request $r): bool => $r->data() === ['entity_id' => 'light.example', 'brightness_pct' => 60]);
        Http::assertSent(static fn (Request $r): bool => $r->data() === ['entity_id' => 'climate.example', 'temperature' => 19.5]);
        $this->assertSame(2, $this->calls());
    }

    public function test_the_layout_is_kept_per_item_and_follows_to_every_screen(): void
    {
        $this->home();
        $spot = ['level' => 'begane-grond', 'room' => 'hal', 'at' => [1.25, -2, 0.5], 'turn' => 90];
        $this->putJson('/api/house/layout/lamp', ['spot' => $spot])->assertOk()->assertExactJson(['data' => ['lamp' => ['spot' => $spot]]]);
        $this->putJson('/api/house/layout/fridge', ['hidden' => true, 'route' => [[0, 1, 0.05]]])->assertOk();
        $this->getJson('/api/house/devices')->assertOk()->assertExactJson(['data' => [
            'status' => 'ready', 'error' => null, 'devices' => HouseReading::named(HouseReading::DEVICES)?->content,
            'layout' => ['lamp' => ['spot' => $spot], 'fridge' => ['hidden' => true, 'route' => [[0, 1, 0.05]]]],
            'house_at' => null,
        ]]);
        $this->assertStringNotContainsString('hal', implode('', DB::table('house_placings')->pluck('content')->map(static fn (mixed $c): string => is_string($c) ? $c : '')->all()).'x');

        $this->putJson('/api/house/layout/fridge', ['hidden' => false])->assertOk()->assertJsonMissingPath('data.fridge');
        $this->putJson('/api/house/layout/toaster', ['hidden' => true])->assertNotFound();
        foreach ([['spot' => ['level' => 'x', 'at' => [1, 2], 'turn' => 0]], ['spot' => [...$spot, 'note' => 'x']], ['route' => []], ['route' => [[0, 0, 900]]], ['hidden' => 'yes']] as $bad) {
            $this->putJson('/api/house/layout/lamp', $bad)->assertUnprocessable();
        }
    }

    public function test_furniture_of_a_lifelike_room_has_a_place_as_well(): void
    {
        $this->home();
        $spot = ['level' => 'begane-grond', 'at' => [1.25, -2, 0], 'turn' => 90];
        $this->putJson('/api/house/layout/piece-bank', ['spot' => $spot])->assertOk()->assertExactJson(['data' => ['piece-bank' => ['spot' => $spot]]]);
        $this->putJson('/api/house/layout/piece-bank', [])->assertOk()->assertJsonMissingPath('data.piece-bank');
        foreach (['piece-', 'piece', 'piece-'.str_repeat('a', 31)] as $other) {
            $this->putJson("/api/house/layout/{$other}", ['hidden' => true])->assertNotFound();
        }
    }

    private function home(?int $answer = 200): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        HouseConnection::query()->create(['base_url' => 'https://home.example.com', 'entity_id' => 'sensor.example_power', 'token' => 'test-token', 'token_hint' => 'oken']);
        $device = static fn (string $id, string $kind, string $entity, ?string $control): array => ['id' => $id, 'name' => $id, 'kind' => $kind, 'area' => null, 'entities' => ['state' => $entity], ...($control === null ? [] : ['control' => $control])];
        HouseReading::store(HouseReading::DEVICES, ['version' => 1, 'devices' => [
            $device('lamp', 'lamp', 'light.example', 'direct'),
            $device('attic', 'lamp', 'light.attic', 'direct'),
            $device('heating', 'thermostat', 'climate.example', 'direct'),
            $device('fryer', 'fryer', 'switch.fryer', 'confirm'),
            $device('fridge', 'fridge', 'switch.fridge', null),
            $device('x-1', 'script', 'script.leaving', 'confirm'),
        ]]);
        Http::fake([
            '*/api/states' => fn () => Http::response([
                self::state('light.example', $this->lamp, ['supported_color_modes' => ['color_temp'], 'min_color_temp_kelvin' => 2000, 'max_color_temp_kelvin' => 5000]),
                self::state('light.attic', 'unavailable'),
                self::state('climate.example', 'heat', ['temperature' => 20, 'min_temp' => 5, 'max_temp' => 35, 'hvac_modes' => ['off', 'heat']]),
                self::state('switch.fryer', 'off'),
                self::state('switch.fridge', 'on'),
                self::state('script.leaving', 'off'),
            ]),
            '*/api/services/*' => static fn () => $answer === null ? throw new ConnectionException('timed out') : Http::response([], $answer),
        ]);
        $this->listen();
    }

    private function listen(): void
    {
        HouseWatch::touch();
        $this->app->make(HouseListener::class)->round();
    }

    private function calls(): int
    {
        return Http::recorded(static fn (Request $r): bool => $r->method() === 'POST')->count();
    }

    /**
     * @return TestResponse<Response>
     */
    private function command(string $device, string $action, mixed $value, ?bool $confirmed = null): TestResponse
    {
        return $this->postJson('/api/house/commands', ['device' => $device, 'action' => $action, 'value' => $value, ...($confirmed === null ? [] : ['confirmed' => $confirmed])]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function state(string $id, string $state, array $attributes = []): array
    {
        return ['entity_id' => $id, 'state' => $state, 'last_changed' => '2026-12-22T09:00:00+00:00', 'attributes' => $attributes];
    }
}

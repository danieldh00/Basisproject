<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HouseLight;
use App\Domains\House\HouseRoom;
use App\Domains\House\HouseRoomTicket;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\House\PrepareHouseLightUploadTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The server computes the light of a room and places it by itself (ADR 0103). The container is played by this test. */
final class HouseLightTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $folder;

    private string $base;

    private string $revision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->folder = sys_get_temp_dir().'/house-light-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->folder);
        config(['house.light_dir' => $this->folder]);
        $this->base = hash('sha256', 'room');
        $this->revision = hash('sha256', 'package');
        $this->show($this->base);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_a_package_becomes_the_light_of_the_room_without_anyone_waiting(): void
    {
        $this->actingAs($this->owner)->getJson('/api/house/light')->assertOk()->assertExactJson(['data' => []]);
        $ticket = $this->ticket();
        $this->send($ticket, 0)->assertOk()->assertExactJson(['data' => ['complete' => false]]);
        $this->assertSame([], app(HouseLight::class)->all());
        $this->send($ticket, 1)->assertOk()->assertExactJson(['data' => ['complete' => true]]);
        $this->send($ticket, 1)->assertForbidden();
        $this->assertSame('package', File::get($this->job('part-000')).File::get($this->job('part-001')));
        $this->assertState('queued', 0);

        $this->report(['state' => 'running', 'progress' => 0.42, 'left' => 1800, 'started_at' => now()->getTimestamp(), 'updated_at' => now()->getTimestamp()]);
        $this->settle();
        $this->actingAs($this->owner)->getJson('/api/house/light')->assertOk()
            ->assertJsonPath('data.0.room', 'boven')->assertJsonPath('data.0.state', 'running')
            ->assertJsonPath('data.0.progress', 0.42)->assertJsonPath('data.0.seconds_left', 1800)->assertJsonPath('data.0.stalled', false);
        $this->assertSame($this->base, app(HouseRoom::class)->revision('boven'));

        $this->finish();
        $this->settle();
        $placed = app(HouseRoom::class)->revision('boven');
        $this->assertNotSame($this->base, $placed);
        $this->assertSame(HouseRoom::MARK.'new phone', app(HouseRoom::class)->read($placed, 'phone'));
        $this->assertSame(1, app(HouseRoom::class)->all()[0]['level']);
        $this->assertDatabaseHas('audit_log', ['event' => 'house.room_saved', 'user_id' => $this->owner->id]);
        $this->assertState('placed', 1);
        // Only the note that it is done stays, and that goes too after a while.
        $this->assertSame(['status.json'], array_map(static fn ($file): string => $file->getFilename(), File::allFiles($this->job())));
        $this->travel(8)->days();
        $this->settle();
        $this->assertDirectoryDoesNotExist($this->job());
    }

    public function test_light_for_furniture_that_was_replaced_is_not_placed(): void
    {
        $this->sendAll();
        $newer = hash('sha256', 'newer');
        $this->show($newer);
        $this->finish();
        $this->settle();
        $this->assertSame($newer, app(HouseRoom::class)->revision('boven'));
        $this->assertState('outdated', 1);
    }

    public function test_a_result_that_is_no_room_is_refused(): void
    {
        $this->sendAll();
        $this->finish('<html></html>');
        $this->settle();
        $this->assertSame($this->base, app(HouseRoom::class)->revision('boven'));
        $this->assertState('failed', 1);
    }

    public function test_a_failure_of_the_container_is_shown_and_silence_too(): void
    {
        $this->sendAll();
        $this->travel(11)->minutes();
        $this->assertTrue(app(HouseLight::class)->all()[0]['stalled']);
        $this->report(['state' => 'failed', 'progress' => 0.3, 'left' => null, 'updated_at' => now()->getTimestamp()]);
        $this->settle();
        $this->assertState('failed', 0.3);
        $this->assertFalse(app(HouseLight::class)->all()[0]['stalled']);
    }

    public function test_a_newer_package_of_the_same_room_replaces_the_one_before(): void
    {
        $this->sendAll();
        $old = $this->job();
        $this->revision = hash('sha256', 'other');
        $this->sendAll();
        $this->assertDirectoryDoesNotExist($old);
        $this->assertCount(1, app(HouseLight::class)->all());
    }

    public function test_the_ticket_opens_this_package_only(): void
    {
        $ticket = $this->ticket();
        $this->send('', 0)->assertForbidden();
        $this->send($ticket, 2)->assertForbidden();
        $this->send($ticket, 0, hash('sha256', 'b'))->assertForbidden();
        $this->post('/api/house/room-upload/shared', ['revision' => $this->revision, 'file' => UploadedFile::fake()->createWithContent('a', HouseRoom::MARK)], $this->headers($ticket))->assertForbidden();
        $this->send(app(HouseRoomTicket::class)->issue($this->owner, 'boven', 1, $this->revision), 0)->assertForbidden();
        $this->getJson('/api/house/light', $this->headers($ticket))->assertUnauthorized();
        $this->assertSame([], File::allFiles($this->folder));
    }

    public function test_only_the_owner_reads_the_progress_and_gets_a_ticket(): void
    {
        $ask = ['room' => 'boven', 'base' => $this->base, 'revision' => $this->revision, 'parts' => 2];
        foreach ([User::factory()->member(), User::factory()->builder()] as $factory) {
            $user = $factory->withTwoFactor()->create();
            $this->actingAs($user)->getJson('/api/house/light')->assertForbidden();
            DashboardServer::actingAs($user)->tool(PrepareHouseLightUploadTool::class, $ask)->assertNotRegistered();
        }
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseLightUploadTool::class, $ask)->assertOk()->assertSee(['light-upload', HouseRoomTicket::HEADER, 'package_format']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.house_light_ticket_given', 'user_id' => $this->owner->id]);
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseLightUploadTool::class, [...$ask, 'base' => hash('sha256', 'old')])->assertHasErrors([__('mcp.house_light_base')]);
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseLightUploadTool::class, [...$ask, 'parts' => 31])->assertHasErrors();
        config(['house.light_dir' => '']);
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseLightUploadTool::class, $ask)->assertHasErrors([__('mcp.house_light_off')]);
        $this->assertSame([], app(HouseLight::class)->all());
    }

    private function settle(): void
    {
        $this->assertSame(0, Artisan::call('house:settle-light'));
    }

    private function show(string $revision): void
    {
        foreach (HouseRoom::PARTS as $part) {
            app(HouseRoom::class)->keep('boven', 1, $revision, $part, HouseRoom::MARK.$part);
        }
    }

    private function ticket(): string
    {
        return app(HouseRoomTicket::class)->issue($this->owner, 'boven', 1, $this->revision, ['base' => $this->base, 'parts' => 2]);
    }

    private function sendAll(): void
    {
        $ticket = $this->ticket();
        $this->send($ticket, 0)->assertOk();
        $this->send($ticket, 1)->assertOk();
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $ticket, int $part, ?string $revision = null): TestResponse
    {
        return $this->post('/api/house/light-upload/'.$part, [
            'revision' => $revision ?? $this->revision,
            'file' => UploadedFile::fake()->createWithContent('part.bin', $part === 0 ? 'pack' : 'age'),
        ], $this->headers($ticket));
    }

    /** @return array<string, string> */
    private function headers(string $ticket): array
    {
        return ['Accept' => 'application/json', HouseRoomTicket::HEADER => $ticket];
    }

    private function job(string $file = ''): string
    {
        return rtrim("{$this->folder}/boven/{$this->revision}/{$file}", '/');
    }

    /** @param array<string, mixed> $status */
    private function report(array $status): void
    {
        File::put($this->job('status.json'), json_encode($status, JSON_THROW_ON_ERROR));
    }

    private function finish(string $mark = HouseRoom::MARK): void
    {
        File::ensureDirectoryExists($this->job('out'));
        foreach (HouseRoom::PARTS as $part) {
            File::put($this->job("out/{$part}.bin"), "{$mark}new {$part}");
        }
        $this->report(['state' => 'done', 'progress' => 1, 'left' => 0, 'updated_at' => now()->getTimestamp()]);
    }

    private function assertState(string $state, float $progress): void
    {
        $job = app(HouseLight::class)->all()[0];
        $this->assertSame([$state, $progress], [$job['state'], $job['progress']]);
    }
}

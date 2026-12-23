<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HouseRoom;
use App\Domains\House\HouseRoomTicket;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\House\PrepareHouseRoomUploadTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The owner's own Claude places a room file with a ticket (ADR 0093); the ticket opens nothing else. */
final class HouseRoomUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $revision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->revision = hash('sha256', 'a');
    }

    public function test_only_the_owner_gets_a_ticket_and_only_for_a_real_revision(): void
    {
        foreach ([User::factory()->member(), User::factory()->builder()] as $factory) {
            DashboardServer::actingAs($factory->withTwoFactor()->create())->tool(PrepareHouseRoomUploadTool::class, ['room' => 'boven', 'level' => 1, 'revision' => $this->revision])->assertNotRegistered();
        }
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseRoomUploadTool::class, ['room' => 'boven', 'level' => 1, 'revision' => 'nee'])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseRoomUploadTool::class, ['room' => 'boven', 'level' => 1, 'revision' => $this->revision])
            ->assertOk()->assertSee(['room-upload', HouseRoomTicket::HEADER, 'desktop']);
        DashboardServer::actingAs($this->owner)->tool(PrepareHouseRoomUploadTool::class, ['room' => 'Boven!', 'level' => 1, 'revision' => $this->revision])->assertHasErrors();
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.house_room_ticket_given', 'user_id' => $this->owner->id]);
    }

    public function test_all_parts_place_the_room_and_use_up_the_ticket(): void
    {
        $ticket = $this->ticket();
        $this->send($ticket, 'shared')->assertOk()->assertExactJson(['data' => ['complete' => false]]);
        $this->send($ticket, 'phone')->assertOk()->assertExactJson(['data' => ['complete' => false]]);
        $this->send($ticket, 'desktop')->assertOk()->assertExactJson(['data' => ['complete' => true]]);

        $this->assertSame($this->revision, app(HouseRoom::class)->revision('boven'));
        $this->assertDatabaseHas('audit_log', ['event' => 'house.room_saved', 'user_id' => $this->owner->id]);
        $this->assertSame([1], array_column(app(HouseRoom::class)->all(), 'level'));
        $this->send($ticket, 'shared')->assertForbidden();
    }

    public function test_without_a_good_ticket_nothing_is_kept(): void
    {
        $ticket = $this->ticket();
        $this->send('', 'shared')->assertForbidden();
        $this->send('verzonnen', 'shared')->assertForbidden();
        $this->send($ticket, 'shared', hash('sha256', 'b'))->assertForbidden();
        $this->send($ticket, 'other')->assertNotFound();
        $this->travel(HouseRoomTicket::MINUTES + 1)->minutes();
        $this->send($ticket, 'shared')->assertForbidden();
        $this->assertDatabaseCount('house_room_files', 0);
    }

    public function test_a_ticket_stops_when_the_account_is_blocked(): void
    {
        $ticket = $this->ticket();
        $this->owner->forceFill(['blocked_at' => now()])->save();
        $this->send($ticket, 'shared')->assertForbidden();
    }

    public function test_the_file_itself_is_checked_and_the_ticket_reads_nothing(): void
    {
        $ticket = $this->ticket();
        $this->send($ticket, 'shared', content: '<html></html>')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->getJson('/api/house/room', [HouseRoomTicket::HEADER => $ticket])->assertUnauthorized();
        $this->deleteJson('/api/house/room', [], [HouseRoomTicket::HEADER => $ticket])->assertUnauthorized();
    }

    private function ticket(): string
    {
        return app(HouseRoomTicket::class)->issue($this->owner, 'boven', 1, $this->revision);
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $ticket, string $part, ?string $revision = null, ?string $content = null): TestResponse
    {
        return $this->post('/api/house/room-upload/'.$part, [
            'revision' => $revision ?? $this->revision,
            'file' => UploadedFile::fake()->createWithContent('part.bin', $content ?? HouseRoom::MARK.$part),
        ], ['Accept' => 'application/json', HouseRoomTicket::HEADER => $ticket]);
    }
}

<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\House\HouseFile;
use App\Domains\House\HouseModel;
use App\Domains\House\HousePlacing;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\House\GetHouseFileTool;
use App\Domains\Mcp\Tools\House\UpdateHouseFileTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The owner's own Claude changes parts of the private house file (ADR 0081); nobody else sees these tools. */
final class HouseFileToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
    }

    public function test_only_the_owner_has_the_tools(): void
    {
        foreach ([User::factory()->member(), User::factory()->builder()] as $factory) {
            $user = $factory->withTwoFactor()->create();
            DashboardServer::actingAs($user)->tool(GetHouseFileTool::class, [])->assertNotRegistered();
            DashboardServer::actingAs($user)->tool(UpdateHouseFileTool::class, [])->assertNotRegistered();
        }
    }

    public function test_without_a_file_both_say_so(): void
    {
        DashboardServer::actingAs($this->owner)->tool(GetHouseFileTool::class, [])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [['path' => 'name', 'json' => '"Huis"']]])->assertHasErrors();
        $this->assertNull(app(HouseFile::class)->current());
    }

    public function test_it_reads_the_whole_file_or_one_part(): void
    {
        $this->house();

        DashboardServer::actingAs($this->owner)->tool(GetHouseFileTool::class, [])->assertOk()->assertSee(['Voorbeeldhuis', 'Keuken']);
        DashboardServer::actingAs($this->owner)->tool(GetHouseFileTool::class, ['path' => 'levels.0.rooms.1'])->assertOk()->assertSee('Keuken')->assertDontSee('Voorbeeldhuis');
        DashboardServer::actingAs($this->owner)->tool(GetHouseFileTool::class, ['path' => 'levels.4'])->assertHasErrors();
    }

    public function test_it_reads_what_the_owner_moved(): void
    {
        $this->house();
        HousePlacing::query()->create(['item' => 'piece-bank', 'content' => ['spot' => ['level' => 'begane-grond', 'at' => [1, 2, 0], 'turn' => 90]]]);

        DashboardServer::actingAs($this->owner)->tool(GetHouseFileTool::class, ['path' => 'layout'])->assertOk()->assertSee(['piece-bank', 'begane-grond'])->assertDontSee('Voorbeeldhuis');
    }

    public function test_it_changes_adds_and_removes_parts_and_gives_the_old_values(): void
    {
        $this->house();

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [
            ['path' => 'levels.0.height', 'json' => '2.61'],
            ['path' => 'levels.0.rooms.2', 'json' => '{"name":"Bijkeuken"}'],
            ['path' => 'levels.0.rooms.0', 'remove' => true],
        ]])->assertOk()->assertSee(['2.5', 'Hal']);

        $this->assertSame(
            ['height' => 2.61, 'rooms' => [['name' => 'Keuken'], ['name' => 'Bijkeuken']]],
            data_get(app(HouseFile::class)->current()?->content, 'levels.0'),
        );
        $this->assertDatabaseCount('house_models', 1);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.house_file_updated', 'user_id' => $this->owner->id]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function wrong(): array
    {
        return [
            'nowhere' => [['path' => 'levels.3.height', 'json' => '2']],
            'a gap in a list' => [['path' => 'levels.0.rooms.7', 'json' => '{}']],
            'removing nothing' => [['path' => 'levels.0.rooms.7', 'remove' => true]],
            'not json' => [['path' => 'name', 'json' => 'Huis']],
            'no value' => [['path' => 'name']],
            'a required part' => [['path' => 'levels', 'remove' => true]],
            'an unknown part' => [['path' => 'script', 'json' => '"x"']],
            'a text too long' => [['path' => 'levels.0.note', 'json' => '"'.str_repeat('a', 300).'"']],
            'a strange path' => [['path' => 'levels..0', 'json' => '1']],
        ];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('wrong')]
    public function test_a_wrong_change_saves_nothing(array $change): void
    {
        $this->house();

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [['path' => 'name', 'json' => '"Ander huis"'], $change]])->assertHasErrors();

        $this->assertSame('Voorbeeldhuis', data_get(app(HouseFile::class)->current()?->content, 'name'));
    }

    private function house(): void
    {
        app(HouseFile::class)->replace([
            'version' => 1,
            'name' => 'Voorbeeldhuis',
            'levels' => [['height' => 2.5, 'rooms' => [['name' => 'Hal'], ['name' => 'Keuken']]]],
            'outside' => ['garden' => [1, 2]],
        ]);
    }

    public function test_a_change_reads_and_writes_the_file_under_one_lock(): void
    {
        $this->house();
        $locked = null;
        HouseModel::retrieved(static function () use (&$locked): void {
            // Taken before the file is read, so a second change waits instead of starting from the old content.
            $locked ??= DB::table('pg_locks')->where('locktype', 'advisory')->where('granted', true)->whereRaw('pid = pg_backend_pid()')->exists();
        });

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [['path' => 'name', 'json' => '"Nieuw"']]])->assertOk();

        $this->assertTrue($locked);
        $this->assertSame('Nieuw', data_get(app(HouseFile::class)->current()?->content, 'name'));
    }
}

<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\House\HouseFile;
use App\Domains\House\HouseFileSchema;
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
            ['path' => 'levels.0.ceiling', 'json' => '2.61'],
            ['path' => 'levels.0.rooms.2', 'json' => (string) json_encode(self::room('bijkeuken', 'Bijkeuken'))],
            ['path' => 'levels.0.rooms.0', 'remove' => true],
        ]])->assertOk()->assertSee(['2.5', 'Hal'])->assertDontSee('ignored');

        $this->assertSame(
            [2.61, ['Keuken', 'Bijkeuken']],
            [data_get(app(HouseFile::class)->current()?->content, 'levels.0.ceiling'), data_get(app(HouseFile::class)->current()?->content, 'levels.0.rooms.*.name')],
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
            'nowhere' => [['path' => 'levels.3.ceiling', 'json' => '2']],
            'a gap in a list' => [['path' => 'levels.0.rooms.7', 'json' => '{}']],
            'removing nothing' => [['path' => 'levels.0.rooms.7', 'remove' => true]],
            'not json' => [['path' => 'name', 'json' => 'Huis']],
            'no value' => [['path' => 'name']],
            'a required part' => [['path' => 'levels', 'remove' => true]],
            'an unknown part' => [['path' => 'script', 'json' => '"x"']],
            'a text too long' => [['path' => 'levels.0.note', 'json' => '"'.str_repeat('a', 300).'"']],
            'an unknown material' => [['path' => 'levels.0.rooms.0.floor', 'json' => '"parket"']],
            'an unknown shape' => [['path' => 'levels.0.items', 'json' => '[{"shape":"piano","at":[1,1,0],"size":[1,1,1]}]']],
            'a text for a number' => [['path' => 'levels.0.ceiling', 'json' => '"2.6"']],
            'a number out of reach' => [['path' => 'levels.0.ceiling', 'json' => '300']],
            'half a step' => [['path' => 'levels.0.stairs', 'json' => '[{"x":[0,1],"y":[0,1],"z":[0,1],"steps":2.5,"up":"back"}]']],
            'a range the wrong way round' => [['path' => 'outside.ground.x', 'json' => '[5,-5]']],
            'too few numbers' => [['path' => 'unmeasured', 'json' => '{"level":"begane-grond","at":[1,2]}']],
            'a missing part' => [['path' => 'levels.0.rooms.0.name', 'remove' => true]],
            'a wrong colour' => [['path' => 'colours', 'json' => '{"wood":"red"}']],
            'a colour for nothing' => [['path' => 'colours', 'json' => '{"gold":"#ffffff"}']],
            'a list for an object' => [['path' => 'outside', 'json' => '[1]']],
            'a line break after an id' => [['path' => 'levels.0.id', 'json' => '"begane-grond\\n"']],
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
            'levels' => [['id' => 'begane-grond', 'name' => 'Begane grond', 'floor' => 0, 'ceiling' => 2.5, 'walls' => [], 'rooms' => [self::room('hal', 'Hal'), self::room('keuken', 'Keuken')]]],
            'outside' => ['ground' => ['x' => [-5, 5], 'y' => [-5, 5.5]]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function room(string $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'outline' => [[0, 0], [2, 0], [2, 2]]];
    }

    public function test_it_says_what_the_page_leaves_out(): void
    {
        $this->house();

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [
            ['path' => 'levels.0.rooms.0.colour', 'json' => '"#ffffff"'],
        ]])->assertOk()->assertSee(['ignored', 'levels.0.rooms.0.colour']);
    }

    public function test_it_says_what_is_wrong_and_where(): void
    {
        $this->house();

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [
            ['path' => 'levels.0.rooms.0.floor', 'json' => '"parket"'],
        ]])->assertHasErrors()->assertSee(['levels.0.rooms.0.floor must be one of: brick', 'planks']);
    }

    public function test_a_file_whose_last_route_is_taken_out_stays_right(): void
    {
        $this->house();
        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [['path' => 'routes', 'json' => '{"solar":[[1,1,0]]}']]])->assertOk();

        DashboardServer::actingAs($this->owner)->tool(UpdateHouseFileTool::class, ['changes' => [['path' => 'routes.solar', 'remove' => true]]])->assertOk();
        $this->assertSame([], data_get(app(HouseFile::class)->current()?->content, 'routes'));
    }

    public function test_the_example_house_of_the_page_is_right(): void
    {
        $example = json_decode((string) file_get_contents(base_path('../frontend/src/huis/demo/house.json')), true);

        $this->assertSame(['problems' => [], 'unknown' => []], HouseFileSchema::check($example));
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

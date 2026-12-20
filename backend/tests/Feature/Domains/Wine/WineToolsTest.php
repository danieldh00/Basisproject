<?php

namespace Tests\Feature\Domains\Wine;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Recipes\UpdateRecipeTool;
use App\Domains\Mcp\Tools\Wines\CreateWineTool;
use App\Domains\Mcp\Tools\Wines\GetTasteProfileTool;
use App\Domains\Mcp\Tools\Wines\ListWinesTool;
use App\Domains\Mcp\Tools\Wines\SetWineVerdictTool;
use App\Domains\Mcp\Tools\Wines\SuggestWinesTool;
use App\Domains\Mcp\Tools\Wines\UpdateWineTool;
use App\Domains\Recipe\Recipe;
use App\Domains\Wine\Wine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wines go in over MCP (ADR 0066): owner only, validated; the owner's verdict has its own tool.
 */
final class WineToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Cannubi',
            'producer' => 'Marchesi di Barolo',
            'vintage' => 2018,
            'kind' => 'red',
            'grapes' => ['Nebbiolo'],
            'country' => 'Italië',
            'alcohol_pct' => 14.5,
            'bottles' => 3,
            'body' => 5,
            'acidity' => 4,
            'tannin' => 5,
            'sweetness' => 1,
            'oak' => 3,
            'fruit' => 3,
            'aromas' => ['kers', 'roos'],
            'sources' => ['https://example.org/barolo'],
            'estimated' => ['drink_until'],
        ];
    }

    public function test_create_stores_the_wine_with_its_profile_and_audits_it(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, $this->input())->assertOk()->assertSee(['Cannubi', 'Nebbiolo']);

        $wine = Wine::query()->sole();
        $this->assertSame(145, $wine->alcohol_tenths);
        $this->assertSame(3, $wine->bottles);
        $this->assertSame(['kers', 'roos'], $wine->aromas);
        $this->assertSame(['drink_until'], $wine->estimated);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.wine_created', 'user_id' => $this->owner->id]);
    }

    public function test_create_rejects_invalid_input(): void
    {
        foreach ([
            $this->input(['kind' => 'beer']),
            $this->input(['name' => '']),
            $this->input(['body' => 6]),
            $this->input(['sources' => ['http://example.org/not-secure']]),
            $this->input(['estimated' => ['name']]),
            $this->input(['bottles' => -1]),
        ] as $input) {
            DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, $input)->assertHasErrors();
        }
        $this->assertSame(0, Wine::query()->count());
    }

    public function test_update_changes_only_what_is_sent_and_the_verdict_has_its_own_tool(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, $this->input())->assertOk();
        $wine = Wine::query()->sole();

        DashboardServer::actingAs($this->owner)->tool(UpdateWineTool::class, ['wine_id' => $wine->id, 'bottles' => 2])->assertOk();
        $this->assertSame(2, $wine->refresh()->bottles);
        $this->assertSame(5, $wine->body);

        DashboardServer::actingAs($this->owner)->tool(SetWineVerdictTool::class, ['wine_id' => $wine->id, 'verdict' => 'liked', 'would_rebuy' => true])->assertOk();
        $this->assertSame('liked', $wine->refresh()->verdict?->value);
        $this->assertNotNull($wine->rated_at);
        DashboardServer::actingAs($this->owner)->tool(SetWineVerdictTool::class, ['wine_id' => $wine->id, 'verdict' => 'amazing'])->assertHasErrors();
    }

    public function test_recipe_pairing_is_set_with_update_recipe_and_wines_are_suggested(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, $this->input())->assertOk();
        $recipe = Recipe::query()->create(['user_id' => $this->owner->id, 'appliance' => 'le_creuset', 'title' => 'Ossobuco', 'scale_by' => 'servings', 'scale_amount' => 4]);

        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'pairing' => ['richness' => 5, 'acidity' => 3, 'protein' => 'red_meat', 'hint' => 'Vol en rood']])->assertOk();
        $this->assertSame('red_meat', $recipe->refresh()->pairingProfile()?->protein);
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'pairing' => ['richness' => 9, 'acidity' => 3, 'protein' => 'red_meat']])->assertHasErrors();

        DashboardServer::actingAs($this->owner)->tool(SuggestWinesTool::class, ['recipe_id' => $recipe->id])->assertOk()->assertSee('Cannubi');
    }

    public function test_reads_work_and_the_taste_profile_is_reported(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, $this->input())->assertOk();

        DashboardServer::actingAs($this->owner)->tool(ListWinesTool::class, [])->assertOk()->assertSee('Cannubi');
        DashboardServer::actingAs($this->owner)->tool(GetTasteProfileTool::class, [])->assertOk()->assertSee('confidence');
    }

    public function test_members_and_builders_do_not_get_the_wine_tools(): void
    {
        foreach ([User::factory()->member()->withTwoFactor()->create(), User::factory()->builder()->withTwoFactor()->create()] as $user) {
            foreach ([CreateWineTool::class, UpdateWineTool::class, ListWinesTool::class, SetWineVerdictTool::class, SuggestWinesTool::class, GetTasteProfileTool::class] as $tool) {
                DashboardServer::actingAs($user)->tool($tool, [])->assertNotRegistered();
            }
        }
        $this->assertSame(0, Wine::query()->count());
    }
}

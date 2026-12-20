<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Recipes\GetRecipeTool;
use App\Domains\Mcp\Tools\Recipes\ListRecipesTool;
use App\Domains\Mcp\Tools\Recipes\UpdateRecipeTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\Wines\CreateWineTool;
use App\Domains\Mcp\Tools\Wines\GetTasteProfileTool;
use App\Domains\Mcp\Tools\Wines\GetWineTool;
use App\Domains\Mcp\Tools\Wines\ListWinesTool;
use App\Domains\Mcp\Tools\Wines\UpdateWineTool;
use App\Domains\Recipe\Recipe;
use App\Domains\Wine\Wine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Recipes and wines are private per account (ADR 0069): the owner and a recipes account (a brother) each see and write
 * only their own, over the API and over MCP. Another account's id is a 404, as if it did not exist.
 */
final class PrivateCookbookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $brother;

    private Recipe $ownerRecipe;

    private Wine $ownerWine;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->brother = User::factory()->recipes()->withTwoFactor()->create();
        $this->ownerRecipe = Recipe::query()->create(['user_id' => $this->owner->id, 'appliance' => 'kamado', 'title' => 'Pulled pork', 'scale_by' => 'servings', 'scale_amount' => 4]);
        $this->ownerWine = Wine::query()->create(['user_id' => $this->owner->id, 'name' => 'Cannubi', 'kind' => 'red', 'bottles' => 2]);
    }

    public function test_a_new_recipe_and_wine_belong_to_the_signed_in_account(): void
    {
        Queue::fake();
        $this->actingAs($this->brother);
        $this->postJson('/api/recipes', ['image_url' => 'https://93.184.216.34/dish.jpg', 'appliance' => 'sauce', 'title' => 'Chimichurri', 'scale_by' => 'servings', 'scale_amount' => 4, 'ingredients' => [['name' => 'Peterselie']], 'steps' => [['body' => 'Hakken.']]])->assertCreated();

        $this->assertSame($this->brother->id, Recipe::query()->withoutGlobalScopes()->where('title', 'Chimichurri')->sole()->user_id);
        $this->assertSame($this->owner->id, Recipe::query()->withoutGlobalScopes()->where('title', 'Pulled pork')->sole()->user_id);
    }

    public function test_lists_only_show_the_own_recipes_and_wines(): void
    {
        $brotherRecipe = Recipe::query()->create(['user_id' => $this->brother->id, 'appliance' => 'sauce', 'title' => 'Salsa', 'scale_by' => 'servings', 'scale_amount' => 2]);
        Wine::query()->create(['user_id' => $this->brother->id, 'name' => 'Rioja', 'kind' => 'red', 'bottles' => 1]);

        $this->actingAs($this->brother)->getJson('/api/recipes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $brotherRecipe->id);
        $this->getJson('/api/wines')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Rioja');

        $this->actingAs($this->owner)->getJson('/api/recipes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Pulled pork');
        $this->getJson('/api/wines')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Cannubi');
    }

    public function test_someone_elses_recipe_and_wine_are_a_404_on_every_route(): void
    {
        $recipe = $this->ownerRecipe->id;
        $wine = $this->ownerWine->id;

        $this->actingAs($this->brother);
        $this->getJson("/api/recipes/{$recipe}")->assertNotFound();
        $this->get("/api/recipes/{$recipe}/image")->assertNotFound();
        $this->postJson("/api/recipes/{$recipe}/archive")->assertNotFound();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $recipe, 'position' => 1, 'seconds' => 60])->assertNotFound();
        $this->getJson("/api/recipes/{$recipe}/wines")->assertNotFound();
        $this->getJson("/api/wines/{$wine}")->assertNotFound();
        $this->get("/api/wines/{$wine}/image")->assertNotFound();
        $this->getJson("/api/wines/{$wine}/recipes")->assertNotFound();
        $this->postJson("/api/wines/{$wine}/verdict", ['verdict' => 'liked'])->assertNotFound();
        $this->postJson("/api/wines/{$wine}/open")->assertNotFound();

        $this->assertNull($this->ownerRecipe->refresh()->archived_at);
        $this->assertSame(2, $this->ownerWine->refresh()->bottles);
        $this->assertNull($this->ownerWine->verdict);
    }

    public function test_the_taste_profile_and_pairings_only_use_own_data(): void
    {
        $this->ownerWine->update(['verdict' => 'liked', 'rated_at' => now()]);

        $this->actingAs($this->brother)->getJson('/api/wines/taste')->assertOk()->assertJsonPath('data.based_on', 0);
    }

    public function test_a_recipes_account_cannot_reach_projects_or_users(): void
    {
        $this->actingAs($this->brother);
        $this->getJson('/api/projects')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_mcp_reads_and_writes_only_the_own_data(): void
    {
        DashboardServer::actingAs($this->brother)->tool(ListRecipesTool::class, [])->assertOk()->assertDontSee('Pulled pork');
        DashboardServer::actingAs($this->brother)->tool(GetRecipeTool::class, ['recipe_id' => $this->ownerRecipe->id])->assertHasErrors();
        DashboardServer::actingAs($this->brother)->tool(UpdateRecipeTool::class, ['recipe_id' => $this->ownerRecipe->id, 'title' => 'Hijacked'])->assertHasErrors();
        DashboardServer::actingAs($this->brother)->tool(ListWinesTool::class, [])->assertOk()->assertDontSee('Cannubi');
        DashboardServer::actingAs($this->brother)->tool(GetWineTool::class, ['wine_id' => $this->ownerWine->id])->assertHasErrors();
        DashboardServer::actingAs($this->brother)->tool(UpdateWineTool::class, ['wine_id' => $this->ownerWine->id, 'bottles' => 9])->assertHasErrors();
        DashboardServer::actingAs($this->brother)->tool(GetTasteProfileTool::class, [])->assertOk();

        $this->assertSame('Pulled pork', $this->ownerRecipe->refresh()->title);
        $this->assertSame(2, $this->ownerWine->refresh()->bottles);

        DashboardServer::actingAs($this->brother)->tool(CreateWineTool::class, ['name' => 'Rioja', 'kind' => 'red', 'bottles' => 3])->assertOk();
        $this->assertSame($this->brother->id, Wine::query()->withoutGlobalScopes()->where('name', 'Rioja')->sole()->user_id);
        DashboardServer::actingAs($this->owner)->tool(ListWinesTool::class, [])->assertOk()->assertDontSee('Rioja');
    }

    public function test_a_recipes_account_has_only_the_recipe_and_wine_tools_over_mcp(): void
    {
        DashboardServer::actingAs($this->brother)->tool(ListRecipesTool::class, [])->assertOk();
        DashboardServer::actingAs($this->brother)->tool(ListOpenRequestsTool::class, [])->assertNotRegistered();
    }
}

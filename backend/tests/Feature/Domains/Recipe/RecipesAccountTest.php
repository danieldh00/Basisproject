<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Recipe\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The recipes account (ADR 0062): reads recipes and cooks in the app, nothing else, enforced on the server.
 */
final class RecipesAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->viewer = User::factory()->recipes()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function recipe(): Recipe
    {
        $recipe = Recipe::query()->create(['appliance' => 'kamado', 'title' => 'Pulled pork', 'scale_by' => 'servings', 'scale_amount' => 4]);
        $recipe->steps()->create(['position' => 1, 'body' => 'Boil.', 'timer_seconds' => 60]);

        return $recipe;
    }

    public function test_can_read_recipes_and_gets_only_recipes_and_push_in_the_app(): void
    {
        $recipe = $this->recipe();

        $this->actingAs($this->viewer)->getJson('/api/recipes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/recipes/'.$recipe->id)->assertOk();
        $this->assertNotSame(403, $this->get('/api/recipes/'.$recipe->id.'/image')->getStatusCode());
        $this->getJson('/api/pwa/config')->assertOk()->assertJsonPath('data.parts', ['recipes', 'push']);
    }

    public function test_cannot_reach_anything_else(): void
    {
        $recipe = $this->recipe();

        $this->actingAs($this->viewer);
        $this->postJson("/api/recipes/{$recipe->id}/archive")->assertForbidden();
        $this->getJson('/api/projects')->assertForbidden();
        $this->getJson('/api/reports')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/recipes', ['X-Pwa-Part' => 'projects'])->assertForbidden()->assertJsonPath('code', 'pwa_part_off');
        $this->getJson('/api/recipes', ['X-Pwa-Part' => 'recipes'])->assertOk();
    }

    public function test_owner_can_create_a_recipes_account_without_projects(): void
    {
        $owner = User::factory()->withTwoFactor()->create();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/users', ['name' => 'Kok', 'email' => 'kok@example.com', 'role' => 'recipes', 'project_ids' => []])
            ->assertCreated()->assertJsonPath('data.role', 'recipes');
        $this->assertDatabaseHas('users', ['email' => 'kok@example.com', 'role' => 'recipes']);
    }
}

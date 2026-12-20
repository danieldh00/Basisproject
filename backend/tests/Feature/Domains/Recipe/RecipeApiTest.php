<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Recipe\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The read API behind the recipe screens of the app (ADR 0054): owner only.
 */
final class RecipeApiTest extends TestCase
{
    use RefreshDatabase;

    private ?User $user = null;

    private function user(): User
    {
        return $this->user ??= User::factory()->withTwoFactor()->create();
    }

    private function recipe(string $title, string $appliance = 'kamado'): Recipe
    {
        $recipe = Recipe::query()->create(['user_id' => $this->user()->id, 'appliance' => $appliance, 'title' => $title, 'scale_by' => 'servings', 'scale_amount' => 4]);
        $recipe->ingredients()->create(['position' => 1, 'name' => 'Water', 'quantity' => '500', 'unit' => 'ml', 'step_position' => 1]);
        $recipe->steps()->create(['position' => 1, 'body' => 'Boil.', 'timer_seconds' => 60]);

        return $recipe;
    }

    private function owner(): self
    {
        return $this->actingAs($this->user());
    }

    public function test_list_is_grouped_by_the_client_and_filtered_by_appliance(): void
    {
        $this->recipe('Pulled pork');
        $this->recipe('Chimichurri', 'sauce');

        $this->owner()->getJson('/api/recipes')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.ingredients');
        $this->getJson('/api/recipes?appliance=sauce')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Chimichurri');
        $this->getJson('/api/recipes?appliance=microwave')->assertUnprocessable();
    }

    public function test_show_returns_ingredients_and_steps(): void
    {
        $recipe = $this->recipe('Pulled pork');

        $this->owner()->getJson('/api/recipes/'.$recipe->id)->assertOk()
            ->assertJsonPath('data.ingredients.0.name', 'Water')
            ->assertJsonPath('data.ingredients.0.quantity', 500)
            ->assertJsonPath('data.ingredients.0.step', 1)
            ->assertJsonPath('data.steps.0.timer_seconds', 60)
            ->assertJsonPath('data.steps.0.illustration_svg', null);
        $this->getJson('/api/recipes/not-a-uuid')->assertNotFound();
        $this->getJson('/api/recipes/00000000-0000-4000-8000-000000000000')->assertNotFound();
    }

    public function test_archive_hides_the_recipe_from_the_list(): void
    {
        $recipe = $this->recipe('Pulled pork');

        $this->owner()->postJson('/api/recipes/'.$recipe->id.'/archive')->assertOk()->assertJsonPath('data.title', 'Pulled pork');
        $this->getJson('/api/recipes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_guests_and_members_are_refused(): void
    {
        $recipe = $this->recipe('Pulled pork');

        $this->getJson('/api/recipes')->assertUnauthorized();
        $this->actingAs(User::factory()->member()->withTwoFactor()->create());
        $this->getJson('/api/recipes')->assertForbidden();
        $this->getJson('/api/recipes/'.$recipe->id)->assertForbidden();
        $this->postJson('/api/recipes/'.$recipe->id.'/archive')->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Domains\Wine;

use App\Domains\Recipe\Recipe;
use App\Domains\Wine\Wine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The read API and the two writes behind the wine screens of the app (ADR 0066): owner only.
 */
final class WineApiTest extends TestCase
{
    use RefreshDatabase;

    private ?User $user = null;

    private function user(): User
    {
        return $this->user ??= User::factory()->withTwoFactor()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function wine(string $name, array $attributes = []): Wine
    {
        return Wine::query()->create($attributes + ['user_id' => $this->user()->id, 'name' => $name, 'kind' => 'red', 'bottles' => 2]);
    }

    private function owner(): self
    {
        return $this->actingAs($this->user());
    }

    public function test_list_and_show_with_filters(): void
    {
        $this->wine('Barolo', ['vintage' => 2018, 'drink_from' => 2020, 'drink_until' => 2040, 'alcohol_tenths' => 145]);
        $this->wine('Chablis', ['kind' => 'white', 'bottles' => 0]);

        $this->owner()->getJson('/api/wines')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/wines?kind=white')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Chablis');
        $this->getJson('/api/wines?in_stock=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Barolo');
        $this->getJson('/api/wines?kind=beer')->assertUnprocessable();
        $barolo = Wine::query()->where('name', 'Barolo')->sole();
        $this->getJson('/api/wines/'.$barolo->id)->assertOk()->assertJsonPath('data.alcohol_pct', 14.5)->assertJsonPath('data.drink_status', 'now');
        $this->getJson('/api/wines/00000000-0000-4000-8000-000000000000')->assertNotFound();
    }

    public function test_verdict_is_saved_and_can_be_changed(): void
    {
        $wine = $this->wine('Rioja');

        $this->owner()->postJson('/api/wines/'.$wine->id.'/verdict', ['verdict' => 'liked', 'would_rebuy' => true, 'impressions' => ['soft', 'fruity']])
            ->assertOk()->assertJsonPath('data.verdict', 'liked')->assertJsonPath('data.would_rebuy', true)->assertJsonPath('data.impressions', ['soft', 'fruity']);
        $this->assertNotNull($wine->refresh()->rated_at);
        $this->postJson('/api/wines/'.$wine->id.'/verdict', ['verdict' => 'tasty'])->assertUnprocessable();
        $this->postJson('/api/wines/'.$wine->id.'/verdict', ['verdict' => 'ok', 'impressions' => ['spicy']])->assertUnprocessable();
        $this->postJson('/api/wines/'.$wine->id.'/verdict', ['verdict' => 'disliked'])->assertOk()->assertJsonPath('data.verdict', 'disliked');
    }

    public function test_open_takes_a_bottle_and_refuses_below_zero(): void
    {
        $wine = $this->wine('Rioja', ['bottles' => 1]);

        $this->owner()->postJson('/api/wines/'.$wine->id.'/open')->assertOk()->assertJsonPath('data.bottles', 0);
        $this->postJson('/api/wines/'.$wine->id.'/open')->assertUnprocessable()->assertJsonPath('code', 'no_bottles');
        $this->assertSame(0, $wine->refresh()->bottles);
    }

    public function test_wines_for_a_recipe_are_ranked_and_unscorable_ones_counted(): void
    {
        $this->wine('Barolo', ['body' => 5, 'acidity' => 3, 'tannin' => 4, 'sweetness' => 1]);
        $this->wine('Pinot Grigio', ['kind' => 'white', 'body' => 2, 'acidity' => 4, 'tannin' => 1, 'sweetness' => 1]);
        $this->wine('No profile');
        $this->wine('Empty bottle', ['bottles' => 0, 'body' => 5]);
        $recipe = Recipe::query()->create(['user_id' => $this->user()->id, 'appliance' => 'le_creuset', 'title' => 'Ossobuco', 'scale_by' => 'servings', 'scale_amount' => 4, 'pairing' => ['richness' => 5, 'acidity' => 3, 'spice' => 0, 'sweetness' => 1, 'protein' => 'red_meat']]);

        $this->owner()->getJson('/api/recipes/'.$recipe->id.'/wines')->assertOk()
            ->assertJsonPath('data.matches.0.wine.name', 'Barolo')
            ->assertJsonPath('data.matches.1.wine.name', 'Pinot Grigio')
            ->assertJsonCount(2, 'data.matches')
            ->assertJsonPath('data.skipped', 1);
    }

    public function test_recipes_for_a_wine_skip_recipes_without_a_pairing(): void
    {
        $wine = $this->wine('Barolo', ['body' => 5, 'acidity' => 3, 'tannin' => 4, 'sweetness' => 1]);
        Recipe::query()->create(['user_id' => $this->user()->id, 'appliance' => 'le_creuset', 'title' => 'Ossobuco', 'scale_by' => 'servings', 'scale_amount' => 4, 'pairing' => ['richness' => 5, 'acidity' => 3, 'spice' => 0, 'sweetness' => 1, 'protein' => 'red_meat']]);
        Recipe::query()->create(['user_id' => $this->user()->id, 'appliance' => 'sauce', 'title' => 'Chimichurri', 'scale_by' => 'servings', 'scale_amount' => 4]);

        $this->owner()->getJson('/api/wines/'.$wine->id.'/recipes')->assertOk()
            ->assertJsonCount(1, 'data.matches')->assertJsonPath('data.matches.0.recipe.title', 'Ossobuco')->assertJsonPath('data.skipped', 1);
    }

    public function test_taste_profile_is_built_from_the_verdicts(): void
    {
        $this->wine('A', ['verdict' => 'liked', 'body' => 2]);
        $this->wine('B', ['verdict' => 'disliked', 'body' => 5, 'bottles' => 0]);

        $this->owner()->getJson('/api/wines/taste')->assertOk()->assertJsonPath('data.based_on', 2)->assertJsonPath('data.confidence', 'none');
    }

    public function test_only_the_owner_reaches_the_wines(): void
    {
        $wine = $this->wine('Rioja');
        $this->getJson('/api/wines')->assertUnauthorized();
        $this->actingAs(User::factory()->withTwoFactor()->member()->create());
        $this->getJson('/api/wines')->assertForbidden();
        $this->postJson('/api/wines/'.$wine->id.'/open')->assertForbidden();
    }
}

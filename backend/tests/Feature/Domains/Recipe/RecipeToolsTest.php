<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Recipes\CreateRecipeTool;
use App\Domains\Mcp\Tools\Recipes\GetRecipeTool;
use App\Domains\Mcp\Tools\Recipes\ListRecipesTool;
use App\Domains\Mcp\Tools\Recipes\UpdateRecipeTool;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeIngredient;
use App\Domains\Recipe\RecipeStep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Recipes go in over MCP (ADR 0054): owner only, validated, drawings sanitized.
 */
final class RecipeToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // the photo download (ADR 0061) has its own tests
        $this->owner = User::factory()->withTwoFactor()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'appliance' => 'kamado',
            'title' => 'Pulled pork',
            'image_url' => 'https://upload.example.org/pulled-pork.jpg',
            'scale_by' => 'weight',
            'scale_amount' => 1800,
            'scale_label' => 'Pork shoulder',
            'temperature_c' => 110,
            'ingredients' => [
                ['name' => 'Pork shoulder', 'quantity' => 1800, 'unit' => 'g'],
                ['name' => 'Charcoal', 'quantity' => 150, 'unit' => 'g', 'scales' => false, 'step' => 1],
                ['name' => 'Salt'],
            ],
            'steps' => [
                ['body' => 'Light the kamado and settle at 110 °C.', 'temperature_c' => 110],
                [
                    'body' => 'Smoke the shoulder.', 'timer_seconds' => 21600, 'timer_scales' => true, 'done_when' => 'Bark is dark and firm.',
                    'illustration_svg' => '<svg viewBox="0 0 300 150" onload="x()"><script>x()</script><circle cx="1" cy="1" r="1"/></svg>',
                ],
            ],
        ];
    }

    public function test_create_stores_recipe_with_lists_in_order_and_cleans_the_drawing(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $this->input())
            ->assertOk()->assertSee(['Pulled pork', 'kamado']);

        $recipe = Recipe::query()->where('title', 'Pulled pork')->sole();
        $this->assertSame('weight', $recipe->scale_by);
        $this->assertSame(1800, $recipe->scale_amount);
        $this->assertSame(['Pork shoulder', 'Charcoal', 'Salt'], RecipeIngredient::query()->where('recipe_id', $recipe->id)->orderBy('position')->pluck('name')->all());
        $this->assertFalse(RecipeIngredient::query()->where('name', 'Charcoal')->sole()->scales);
        $this->assertSame(1, RecipeIngredient::query()->where('name', 'Charcoal')->sole()->step_position);
        $this->assertNull(RecipeIngredient::query()->where('name', 'Salt')->sole()->step_position);
        $step = RecipeStep::query()->where('recipe_id', $recipe->id)->where('position', 2)->sole();
        $this->assertTrue($step->timer_scales);
        $this->assertNotNull($step->illustration_svg);
        $this->assertStringContainsString('<circle', $step->illustration_svg);
        $this->assertStringNotContainsString('script', $step->illustration_svg);
        $this->assertStringNotContainsString('onload', $step->illustration_svg);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.recipe_created', 'user_id' => $this->owner->id]);
    }

    public function test_create_rejects_invalid_input(): void
    {
        foreach ([
            $this->input(['appliance' => 'microwave']),
            $this->input(['title' => '']),
            $this->input(['heat_source' => 'campfire']),
            $this->input(['scale_by' => 'colour']),
            $this->input(['ingredients' => []]),
            $this->input(['steps' => [['body' => 'Fry', 'heat_level' => 10]]]),
            $this->input(['steps' => [['body' => 'Fry', 'illustration_svg' => '<svg><circle r="1"/></svg>']]]),
            $this->input(['steps' => [['body' => 'Fry', 'illustration_svg' => 'not a drawing']]]),
        ] as $input) {
            DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $input)->assertHasErrors();
        }
        $this->assertSame(0, Recipe::query()->count());
    }

    public function test_update_changes_fields_and_replaces_lists_only_when_sent(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $this->input())->assertOk();
        $recipe = Recipe::query()->sole();

        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'title' => 'Pulled pork 12h', 'heat_source' => 'oven'])->assertOk();
        $this->assertSame('Pulled pork 12h', $recipe->refresh()->title);
        $this->assertSame(3, RecipeIngredient::query()->where('recipe_id', $recipe->id)->count());
        $this->assertSame(2, RecipeStep::query()->where('recipe_id', $recipe->id)->count());

        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'steps' => [['body' => 'Only step']]])
            ->assertHasErrors(['Send the full ingredients list too']);
        $this->assertSame(2, RecipeStep::query()->where('recipe_id', $recipe->id)->count());
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'steps' => [['body' => 'Only step']], 'ingredients' => [['name' => 'Pork'], ['name' => 'Charcoal'], ['name' => 'Salt']]])->assertOk();
        $this->assertSame(['Only step'], RecipeStep::query()->where('recipe_id', $recipe->id)->pluck('body')->all());
        $this->assertSame(3, RecipeIngredient::query()->where('recipe_id', $recipe->id)->count());

        // No ingredient names a step any more: the steps may change on their own.
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'steps' => [['body' => 'One'], ['body' => 'Two']]])->assertOk();
    }

    public function test_update_keeps_drawings_unless_sent_explicitly(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $this->input())->assertOk();
        $recipe = Recipe::query()->sole();

        // A typo fix in step 2 without a drawing: the drawing of step 2 stays.
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'steps' => [
            ['body' => 'Light the kamado.'],
            ['body' => 'Smoke the pork shoulder.'],
        ]])->assertOk();
        $step = RecipeStep::query()->where('recipe_id', $recipe->id)->where('position', 2)->sole();
        $this->assertSame('Smoke the pork shoulder.', $step->body);
        $this->assertNotNull($step->illustration_svg);

        // A new drawing replaces it, an empty string removes it.
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'steps' => [
            ['body' => 'Light the kamado.', 'illustration_svg' => '<svg viewBox="0 0 300 150"><rect width="3" height="3"/></svg>'],
            ['body' => 'Smoke the pork shoulder.', 'illustration_svg' => ''],
        ]])->assertOk();
        $this->assertStringContainsString('<rect', (string) RecipeStep::query()->where('recipe_id', $recipe->id)->where('position', 1)->sole()->illustration_svg);
        $this->assertNull(RecipeStep::query()->where('recipe_id', $recipe->id)->where('position', 2)->sole()->illustration_svg);
    }

    public function test_update_and_get_unknown_recipe_say_so(): void
    {
        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => '00000000-0000-4000-8000-000000000000', 'title' => 'X'])
            ->assertHasErrors(['Recipe not found']);
        DashboardServer::actingAs($this->owner)->tool(GetRecipeTool::class, ['recipe_id' => '00000000-0000-4000-8000-000000000000'])
            ->assertHasErrors(['Recipe not found']);
    }

    public function test_list_filters_by_appliance_and_get_hides_the_drawing(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $this->input())->assertOk();
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $this->input(['appliance' => 'sauce', 'title' => 'Chimichurri']))->assertOk();

        DashboardServer::actingAs($this->owner)->tool(ListRecipesTool::class, ['appliance' => 'sauce'])
            ->assertOk()->assertSee('Chimichurri')->assertDontSee('Pulled pork');
        DashboardServer::actingAs($this->owner)->tool(ListRecipesTool::class)->assertOk()->assertSee(['Chimichurri', 'Pulled pork']);

        $id = Recipe::query()->where('title', 'Pulled pork')->sole()->id;
        DashboardServer::actingAs($this->owner)->tool(GetRecipeTool::class, ['recipe_id' => $id])
            ->assertOk()->assertSee(['has_illustration', 'Smoke the shoulder.'])->assertDontSee('<circle');
    }

    public function test_members_and_builders_do_not_get_the_recipe_tools(): void
    {
        foreach ([User::factory()->member()->withTwoFactor()->create(), User::factory()->builder()->withTwoFactor()->create()] as $user) {
            foreach ([CreateRecipeTool::class, UpdateRecipeTool::class, ListRecipesTool::class, GetRecipeTool::class] as $tool) {
                DashboardServer::actingAs($user)->tool($tool, [])->assertNotRegistered();
            }
        }
    }
}

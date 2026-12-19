<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Recipe\FetchRecipeImageJob;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Writing a recipe by hand from the app: owner only, same rules as the MCP tool, photo by upload or link.
 */
final class StoreRecipeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'appliance' => 'kamado',
            'title' => 'Pulled pork',
            'scale_by' => 'weight',
            'scale_amount' => 1500,
            'scale_label' => 'varkensschouder',
            'ingredients' => [['name' => 'Varkensschouder', 'quantity' => 1500, 'unit' => 'g', 'step' => 2]],
            'steps' => [
                ['body' => 'Rub inwrijven.'],
                ['body' => 'Kamado op 120 °C.', 'timer_seconds' => 36000, 'done_when' => 'Kern 93 °C'],
            ],
        ];
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    public function test_owner_creates_a_recipe_with_an_uploaded_photo(): void
    {
        Queue::fake();

        $response = $this->actingAs(User::factory()->withTwoFactor()->create())
            ->postJson('/api/recipes', $this->payload() + ['image' => 'data:image/png;base64,'.$this->png()])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Pulled pork')
            ->assertJsonPath('data.has_image', true)
            ->assertJsonPath('data.image.status', 'ready')
            ->assertJsonCount(2, 'data.steps')
            ->assertJsonPath('data.ingredients.0.step', 2);

        $id = $response->json('data.id');
        $this->assertIsString($id);
        $this->assertSame(1, RecipeImage::query()->where('recipe_id', $id)->count());
        $this->get('/api/recipes/'.$id.'/image')->assertOk()->assertHeader('Content-Type', 'image/png');
        Queue::assertNothingPushed();
    }

    public function test_a_photo_link_is_queued_for_download(): void
    {
        Queue::fake();

        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->postJson('/api/recipes', $this->payload() + ['image_url' => 'https://example.com/pork.jpg'])
            ->assertCreated()->assertJsonPath('data.image.status', 'pending');

        Queue::assertPushed(FetchRecipeImageJob::class);
    }

    public function test_photo_is_required_and_link_and_upload_exclude_each_other(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->postJson('/api/recipes', $this->payload())->assertUnprocessable()->assertJsonValidationErrors(['image', 'image_url']);
        $this->postJson('/api/recipes', $this->payload() + ['image' => $this->png(), 'image_url' => 'https://example.com/a.jpg'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image_url']);
        $this->postJson('/api/recipes', $this->payload() + ['image' => base64_encode('geen plaatje')])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertSame(0, Recipe::query()->count());
    }

    public function test_rules_of_the_mcp_tool_apply(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $payload = array_replace($this->payload(), [
            'appliance' => 'microwave',
            'steps' => [['body' => 'Rub inwrijven.'], ['body' => 'Roken.', 'heat_level' => 12]],
            'image' => $this->png(),
        ]);

        $this->postJson('/api/recipes', $payload)->assertUnprocessable()->assertJsonValidationErrors(['appliance', 'steps.1.heat_level']);
    }

    public function test_guests_members_and_the_recipes_account_cannot_create(): void
    {
        $payload = $this->payload() + ['image' => $this->png()];

        $this->postJson('/api/recipes', $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->member()->withTwoFactor()->create())->postJson('/api/recipes', $payload)->assertForbidden();
        $this->actingAs(User::factory()->recipes()->withTwoFactor()->create())->postJson('/api/recipes', $payload)->assertForbidden();
        $this->assertSame(0, Recipe::query()->count());
    }
}

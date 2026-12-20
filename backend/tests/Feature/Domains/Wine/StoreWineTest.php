<?php

namespace Tests\Feature\Domains\Wine;

use App\Domains\Wine\FetchWineImageJob;
use App\Domains\Wine\Wine;
use App\Domains\Wine\WineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Adding a wine by hand from the app: same rules as the MCP tool, the photo by upload or link, private per account.
 */
final class StoreWineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    public function test_a_wine_is_added_with_an_uploaded_photo_and_belongs_to_the_account(): void
    {
        $owner = User::factory()->withTwoFactor()->create();

        $this->actingAs($owner)->postJson('/api/wines', ['name' => 'Rioja Reserva', 'kind' => 'red', 'vintage' => 2019, 'bottles' => 2, 'image' => 'data:image/png;base64,'.$this->png()])
            ->assertCreated()->assertJsonPath('data.name', 'Rioja Reserva')->assertJsonPath('data.bottles', 2)->assertJsonPath('data.image.status', 'ready');

        $wine = Wine::query()->withoutGlobalScopes()->sole();
        $this->assertSame($owner->id, $wine->user_id);
        $this->assertSame('image/png', WineImage::query()->whereKey($wine->id)->sole()->mime);
        $this->get('/api/wines/'.$wine->id.'/image')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_a_wine_without_photo_and_a_photo_link_that_is_queued(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->postJson('/api/wines', ['name' => 'Chablis', 'kind' => 'white'])->assertCreated()->assertJsonPath('data.image.status', 'none');
        $this->postJson('/api/wines', ['name' => 'Barolo', 'kind' => 'red', 'image_url' => 'https://example.com/barolo.jpg'])->assertCreated()->assertJsonPath('data.image.status', 'pending');
        Queue::assertPushed(FetchWineImageJob::class, 1);
    }

    public function test_the_rules_of_the_mcp_tool_apply_and_link_and_upload_exclude_each_other(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->postJson('/api/wines', ['name' => 'Rioja'])->assertUnprocessable()->assertJsonValidationErrors(['kind']);
        $this->postJson('/api/wines', ['name' => 'Rioja', 'kind' => 'beer'])->assertUnprocessable();
        $this->postJson('/api/wines', ['name' => 'Rioja', 'kind' => 'red', 'image' => $this->png(), 'image_url' => 'https://example.com/a.jpg'])->assertUnprocessable()->assertJsonValidationErrors(['image_url']);
        $this->postJson('/api/wines', ['name' => 'Rioja', 'kind' => 'red', 'image' => base64_encode('geen plaatje')])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertSame(0, Wine::query()->withoutGlobalScopes()->count());
    }

    public function test_a_recipes_account_can_add_but_guests_and_members_cannot(): void
    {
        $payload = ['name' => 'Rioja', 'kind' => 'red'];
        $this->postJson('/api/wines', $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->member()->withTwoFactor()->create())->postJson('/api/wines', $payload)->assertForbidden();
        $this->actingAs(User::factory()->recipes()->withTwoFactor()->create())->postJson('/api/wines', $payload)->assertCreated();
    }

    public function test_a_photo_is_added_to_an_existing_wine_and_replaced_later(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $id = $this->actingAs($owner)->postJson('/api/wines', ['name' => 'Chablis', 'kind' => 'white'])->assertCreated()->json('data.id');
        $this->assertIsString($id);

        $this->postJson('/api/wines/'.$id.'/photo', ['image' => $this->png()])->assertOk()->assertJsonPath('data.image.status', 'ready');
        $first = WineImage::query()->whereKey($id)->sole()->source_url;
        $this->postJson('/api/wines/'.$id.'/photo', ['image' => 'data:image/png;base64,'.$this->png()])->assertOk();
        $this->assertSame(1, WineImage::query()->count());
        $this->assertNotSame($first, WineImage::query()->whereKey($id)->sole()->source_url);
        $this->get('/api/wines/'.$id.'/image')->assertOk();

        $this->postJson('/api/wines/'.$id.'/photo', ['image' => base64_encode('geen plaatje')])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->postJson('/api/wines/'.$id.'/photo', [])->assertUnprocessable();
        $this->postJson('/api/wines/00000000-0000-4000-8000-000000000000/photo', ['image' => $this->png()])->assertNotFound();
    }

    public function test_another_account_cannot_put_a_photo_on_my_wine(): void
    {
        $id = $this->actingAs(User::factory()->withTwoFactor()->create())->postJson('/api/wines', ['name' => 'Chablis', 'kind' => 'white'])->json('data.id');
        $this->assertIsString($id);

        $this->actingAs(User::factory()->recipes()->withTwoFactor()->create())->postJson('/api/wines/'.$id.'/photo', ['image' => $this->png()])->assertNotFound();
        $this->actingAs(User::factory()->member()->withTwoFactor()->create())->postJson('/api/wines/'.$id.'/photo', ['image' => $this->png()])->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Recipes\CreateRecipeTool;
use App\Domains\Mcp\Tools\Recipes\GetRecipeTool;
use App\Domains\Mcp\Tools\Recipes\UpdateRecipeTool;
use App\Domains\Recipe\FetchRecipeImageJob;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeImage;
use App\Domains\Recipe\RecipeImageFetcher;
use App\Domains\Report\ReportImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

/**
 * The photo of a recipe (ADR 0061): mandatory at creation, downloaded by the queue worker with the safeguards against
 * calls to the LAN, shown from our own clean copy.
 */
final class RecipeImageTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = 'https://93.184.216.34/dish.jpg';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function recipe(string $url = self::URL): Recipe
    {
        $recipe = Recipe::query()->create(['user_id' => $this->owner->id, 'appliance' => 'kamado', 'title' => 'Pulled pork', 'scale_by' => 'servings', 'scale_amount' => 4, 'image_url' => $url]);
        $recipe->ingredients()->create(['position' => 1, 'name' => 'Water', 'quantity' => '500', 'unit' => 'ml']);
        $recipe->steps()->create(['position' => 1, 'body' => 'Boil.']);

        return $recipe;
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(40, 30);
        $this->assertNotFalse($image);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function runJob(Recipe $recipe, string $url = self::URL): void
    {
        app()->call([new FetchRecipeImageJob($recipe->id, $url), 'handle']);
    }

    public function test_a_new_recipe_needs_a_photo_link_and_queues_the_download(): void
    {
        Queue::fake();
        $input = ['appliance' => 'kamado', 'title' => 'Pulled pork', 'ingredients' => [['name' => 'Pork']], 'steps' => [['body' => 'Smoke it.']]];

        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $input)->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $input + ['image_url' => 'http://example.org/a.jpg'])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $input + ['image_url' => 'https://user:pw@example.org/a.jpg'])->assertHasErrors();
        Queue::assertNothingPushed();

        DashboardServer::actingAs($this->owner)->tool(CreateRecipeTool::class, $input + ['image_url' => 'https://example.org/a.jpg'])->assertOk()->assertSee('pending');
        Queue::assertPushed(FetchRecipeImageJob::class, fn (FetchRecipeImageJob $job): bool => $job->url === 'https://example.org/a.jpg');
        $this->assertSame('https://example.org/a.jpg', Recipe::query()->where('title', 'Pulled pork')->sole()->image_url);
    }

    public function test_the_worker_stores_a_clean_copy_that_the_owner_can_view(): void
    {
        $recipe = $this->recipe();
        Http::fake([self::URL => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg'])]);

        $this->runJob($recipe);

        $stored = RecipeImage::query()->whereKey($recipe->id)->sole();
        $this->assertSame('image/jpeg', $stored->mime);
        $this->assertSame(self::URL, $stored->source_url);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::URL);

        $this->actingAs($this->owner)->getJson('/api/recipes/'.$recipe->id)->assertOk()->assertJsonPath('data.has_image', true)->assertJsonPath('data.image.status', 'ready');
        $this->get('/api/recipes/'.$recipe->id.'/image')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/recipes')->assertOk()->assertJsonPath('data.0.has_image', true);

        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->get('/api/recipes/'.$recipe->id.'/image')->assertForbidden();
    }

    public function test_addresses_on_the_lan_are_never_called(): void
    {
        Http::fake();
        foreach (['https://10.0.0.5/a.jpg', 'https://127.0.0.1/a.jpg', 'https://169.254.169.254/latest', 'https://192.168.1.10/a.jpg', 'https://[::1]/a.jpg'] as $url) {
            $recipe = $this->recipe($url);
            $this->runJob($recipe, $url);
            $this->assertSame('blocked_host', $recipe->refresh()->image_error, $url);
        }
        foreach (['http://93.184.216.34/a.jpg', 'https://93.184.216.34:8443/a.jpg'] as $url) {
            $recipe = $this->recipe($url);
            $this->runJob($recipe, $url);
            $this->assertSame('blocked_url', $recipe->refresh()->image_error, $url);
        }
        Http::assertNothingSent();
        $this->assertSame(0, RecipeImage::query()->count());
    }

    public function test_a_redirect_to_a_private_address_is_refused(): void
    {
        $recipe = $this->recipe();
        Http::fake([self::URL => Http::response('', 302, ['Location' => 'https://10.0.0.5/secret.jpg'])]);

        $this->runJob($recipe);

        $this->assertSame('blocked_host', $recipe->refresh()->image_error);
        Http::assertSentCount(1);
    }

    public function test_a_public_redirect_is_followed(): void
    {
        $recipe = $this->recipe();
        Http::fake([
            self::URL => Http::response('', 301, ['Location' => '/final.jpg']),
            'https://93.184.216.34/final.jpg' => Http::response($this->jpeg(), 200),
        ]);

        $this->runJob($recipe);

        $this->assertNull($recipe->refresh()->image_error);
        $this->assertSame(1, RecipeImage::query()->count());
    }

    public function test_something_that_is_not_an_image_or_does_not_exist_is_reported(): void
    {
        $recipe = $this->recipe();
        Http::fake([self::URL => Http::sequence()->push('<html>hello</html>', 200, ['Content-Type' => 'image/jpeg'])->push('', 404)]);
        $this->runJob($recipe);
        $this->assertSame('not_image', $recipe->refresh()->image_error);

        $this->runJob($recipe);
        $this->assertSame('download', $recipe->refresh()->image_error);

        $this->actingAs($this->owner)->getJson('/api/recipes/'.$recipe->id)->assertOk()->assertJsonPath('data.image.status', 'failed')->assertJsonPath('data.image.error', 'download')->assertJsonPath('data.has_image', false);
        $this->get('/api/recipes/'.$recipe->id.'/image')->assertNotFound();
    }

    public function test_a_server_error_is_retried_by_the_job(): void
    {
        $recipe = $this->recipe();
        Http::fake([self::URL => Http::response('', 503)]);

        $this->expectException(ConnectionException::class);
        $this->runJob($recipe);
    }

    public function test_a_newer_link_replaces_the_photo_and_an_outdated_download_does_nothing(): void
    {
        Queue::fake();
        $recipe = $this->recipe();
        $recipe->image_error = 'download';
        $recipe->save();

        DashboardServer::actingAs($this->owner)->tool(UpdateRecipeTool::class, ['recipe_id' => $recipe->id, 'image_url' => 'https://93.184.216.34/new.jpg'])->assertOk()->assertSee('pending');
        $this->assertNull($recipe->refresh()->image_error);
        Queue::assertPushed(FetchRecipeImageJob::class, fn (FetchRecipeImageJob $job): bool => $job->url === 'https://93.184.216.34/new.jpg');

        Http::fake();
        $this->runJob($recipe, self::URL);
        Http::assertNothingSent();
        $this->assertSame(0, RecipeImage::query()->count());

        DashboardServer::actingAs($this->owner)->tool(GetRecipeTool::class, ['recipe_id' => $recipe->id])->assertOk()->assertSee('new.jpg');
    }

    public function test_a_job_that_breaks_for_another_reason_ends_as_failed_at_once_and_not_as_pending(): void
    {
        $recipe = $this->recipe();
        Http::fake(static fn () => throw new RuntimeException('boom at https://example.org/x?y=1 here'));

        FetchRecipeImageJob::dispatchSync($recipe->id, self::URL);

        $this->assertSame('job:RuntimeException: boom at <url> here', $recipe->refresh()->image_error);
        $this->actingAs($this->owner)->getJson('/api/recipes/'.$recipe->id)->assertOk()
            ->assertJsonPath('data.image.status', 'failed')->assertJsonPath('data.image.error', 'job:RuntimeException: boom at <url> here');
    }

    public function test_the_failed_hook_also_leaves_an_error_for_a_job_the_queue_gives_up_on(): void
    {
        $recipe = $this->recipe();
        (new FetchRecipeImageJob($recipe->id, self::URL))->failed(new RuntimeException(str_repeat('x', 500)));

        $error = $recipe->refresh()->image_error;
        $this->assertNotNull($error);
        $this->assertSame(300, mb_strlen($error));
        $this->assertStringStartsWith('job:RuntimeException: xxx', $error);
    }

    public function test_the_download_stops_at_the_size_limit_with_guzzles_progress_option(): void
    {
        $this->recipe();
        Http::fake(function (Request $request, array $options): never {
            $progress = $options['progress'] ?? null;
            $this->assertIsCallable($progress);
            $this->assertArrayNotHasKey(CURLOPT_PROGRESSFUNCTION, is_array($options['curl'] ?? null) ? $options['curl'] : []);
            $this->assertTrue($progress(0, ReportImage::MAX_BYTES + 1, 0, 0));
            throw new RuntimeException('aborted by the progress callback');
        });

        $this->assertSame('too_large', app(RecipeImageFetcher::class)->fetch(self::URL));
    }

    public function test_a_second_copy_of_the_job_does_nothing_when_the_photo_is_already_stored(): void
    {
        $recipe = $this->recipe();
        Http::fake([self::URL => Http::response($this->jpeg(), 200)]);
        $this->runJob($recipe);
        $this->runJob($recipe);

        Http::assertSentCount(1);
        $this->assertSame(1, RecipeImage::query()->count());
    }

    public function test_the_sweep_queues_only_recipes_that_still_wait_for_their_photo(): void
    {
        Queue::fake();
        $waiting = $this->recipe('https://93.184.216.34/a.jpg');
        $failed = $this->recipe('https://93.184.216.34/b.jpg');
        $failed->forceFill(['image_error' => 'download'])->save();
        $done = $this->recipe('https://93.184.216.34/c.jpg');
        RecipeImage::query()->create(['recipe_id' => $done->id, 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size' => 1, 'content' => 'AA==', 'source_url' => 'https://93.184.216.34/c.jpg']);
        $archived = $this->recipe('https://93.184.216.34/d.jpg');
        $archived->forceFill(['archived_at' => now()])->save();
        $stale = $this->recipe('https://93.184.216.34/e.jpg');
        RecipeImage::query()->create(['recipe_id' => $stale->id, 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size' => 1, 'content' => 'AA==', 'source_url' => 'https://93.184.216.34/old.jpg']);

        $command = $this->artisan('recipes:fetch-images');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutput('2 foto-downloads klaargezet.')->assertSuccessful()->run();

        Queue::assertPushed(FetchRecipeImageJob::class, 2);
        Queue::assertPushed(FetchRecipeImageJob::class, fn (FetchRecipeImageJob $job): bool => $job->recipeId === $waiting->id);
        Queue::assertPushed(FetchRecipeImageJob::class, fn (FetchRecipeImageJob $job): bool => $job->recipeId === $stale->id);
    }

    public function test_the_job_is_unique_per_recipe_and_link(): void
    {
        $one = new FetchRecipeImageJob('a', 'https://93.184.216.34/a.jpg');
        $this->assertSame($one->uniqueId(), (new FetchRecipeImageJob('a', 'https://93.184.216.34/a.jpg'))->uniqueId());
        $this->assertNotSame($one->uniqueId(), (new FetchRecipeImageJob('a', 'https://93.184.216.34/b.jpg'))->uniqueId());
    }
}

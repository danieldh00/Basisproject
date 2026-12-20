<?php

namespace Tests\Feature\Domains\Wine;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Wines\CreateWineTool;
use App\Domains\Mcp\Tools\Wines\UpdateWineTool;
use App\Domains\Wine\FetchWineImageJob;
use App\Domains\Wine\Wine;
use App\Domains\Wine\WineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * The bottle photo of a wine (ADR 0067): Claude sends a link, the queue worker downloads it (same safeguards as the
 * recipe photo), the app shows our own clean copy.
 */
final class WineImageTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = 'https://93.184.216.34/bottle.jpg';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function wine(?string $url = self::URL): Wine
    {
        return Wine::query()->create(['user_id' => $this->owner->id, 'name' => 'Barolo', 'kind' => 'red', 'bottles' => 1, 'image_url' => $url]);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(40, 30);
        $this->assertNotFalse($image);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function runJob(Wine $wine, string $url = self::URL): void
    {
        app()->call([new FetchWineImageJob($wine->id, $url), 'handle']);
    }

    public function test_create_and_update_over_mcp_queue_the_download_and_reject_http_links(): void
    {
        Queue::fake();
        DashboardServer::actingAs($this->owner)->tool(CreateWineTool::class, ['name' => 'Cannubi', 'kind' => 'red', 'image_url' => self::URL])->assertOk();
        $wine = Wine::query()->sole();
        Queue::assertPushed(FetchWineImageJob::class, fn (FetchWineImageJob $job): bool => $job->wineId === $wine->id && $job->url === self::URL);
        $this->assertSame('pending', $this->actingAs($this->owner)->getJson('/api/wines/'.$wine->id)->json('data.image.status'));

        DashboardServer::actingAs($this->owner)->tool(UpdateWineTool::class, ['wine_id' => $wine->id, 'image_url' => 'http://example.org/a.jpg'])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(UpdateWineTool::class, ['wine_id' => $wine->id, 'image_url' => 'https://93.184.216.34/other.jpg'])->assertOk();
        Queue::assertPushed(FetchWineImageJob::class, 2);
        $this->assertSame('https://93.184.216.34/other.jpg', $wine->refresh()->image_url);
    }

    public function test_the_worker_stores_a_clean_copy_that_the_owner_can_view(): void
    {
        $wine = $this->wine();
        Http::fake([self::URL => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg'])]);

        $this->runJob($wine);

        $stored = WineImage::query()->whereKey($wine->id)->sole();
        $this->assertSame('image/jpeg', $stored->mime);
        $this->assertSame(self::URL, $stored->source_url);

        $this->actingAs($this->owner)->getJson('/api/wines/'.$wine->id)->assertOk()->assertJsonPath('data.image.status', 'ready');
        $this->get('/api/wines/'.$wine->id.'/image')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');

        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->get('/api/wines/'.$wine->id.'/image')->assertForbidden();
    }

    public function test_a_wine_without_photo_has_no_image_and_a_bad_download_is_reported(): void
    {
        $plain = $this->wine(null);
        $this->actingAs($this->owner)->get('/api/wines/'.$plain->id.'/image')->assertNotFound();
        $this->getJson('/api/wines/'.$plain->id)->assertJsonPath('data.image.status', 'none');

        $wine = $this->wine();
        Http::fake([self::URL => Http::response('<html>hello</html>', 200, ['Content-Type' => 'image/jpeg'])]);
        $this->runJob($wine);
        $this->assertSame('not_image', $wine->refresh()->image_error);
        $this->getJson('/api/wines/'.$wine->id)->assertJsonPath('data.image.status', 'failed')->assertJsonPath('data.image.error', 'not_image');

        $lan = $this->wine('https://10.0.0.5/a.jpg');
        Http::fake();
        $this->runJob($lan, 'https://10.0.0.5/a.jpg');
        $this->assertSame('blocked_host', $lan->refresh()->image_error);
        Http::assertNothingSent();
    }

    public function test_an_outdated_download_does_nothing_and_a_new_link_clears_the_error(): void
    {
        $wine = $this->wine();
        Http::fake();
        $this->runJob($wine, 'https://93.184.216.34/old.jpg');
        $this->assertSame(0, WineImage::query()->count());
        Http::assertNothingSent();

        $wine->forceFill(['image_error' => 'download'])->save();
        Queue::fake();
        DashboardServer::actingAs($this->owner)->tool(UpdateWineTool::class, ['wine_id' => $wine->id, 'image_url' => 'https://93.184.216.34/new.jpg'])->assertOk();
        $this->assertNull($wine->refresh()->image_error);
    }

    public function test_a_second_copy_of_the_job_does_nothing_and_the_job_is_unique(): void
    {
        $wine = $this->wine();
        Http::fake([self::URL => Http::response($this->jpeg(), 200)]);
        $this->runJob($wine);
        $this->runJob($wine);
        Http::assertSentCount(1);
        $this->assertSame(1, WineImage::query()->count());
        $this->assertSame(
            (new FetchWineImageJob($wine->id, self::URL))->uniqueId(),
            (new FetchWineImageJob($wine->id, self::URL))->uniqueId(),
        );
    }

    public function test_the_failed_hook_leaves_an_error(): void
    {
        $wine = $this->wine();
        (new FetchWineImageJob($wine->id, self::URL))->failed(new \RuntimeException('boom at https://example.org/x here'));
        $this->assertSame('job:RuntimeException: boom at <url> here', $wine->refresh()->image_error);
    }

    public function test_the_sweep_queues_only_wines_that_still_wait_for_their_photo(): void
    {
        Queue::fake();
        $waiting = $this->wine('https://93.184.216.34/a.jpg');
        $failed = $this->wine('https://93.184.216.34/b.jpg');
        $failed->forceFill(['image_error' => 'download'])->save();
        $done = $this->wine('https://93.184.216.34/c.jpg');
        WineImage::query()->create(['wine_id' => $done->id, 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size' => 1, 'content' => 'AA==', 'source_url' => 'https://93.184.216.34/c.jpg']);
        $this->wine(null);

        $command = $this->artisan('wines:fetch-images');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutput('1 foto-downloads klaargezet.')->assertSuccessful()->run();

        Queue::assertPushed(FetchWineImageJob::class, 1);
        Queue::assertPushed(FetchWineImageJob::class, fn (FetchWineImageJob $job): bool => $job->wineId === $waiting->id);
    }
}

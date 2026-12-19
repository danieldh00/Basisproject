<?php

namespace Tests\Feature\Domains\Recipe;

use App\Domains\Push\Base64Url;
use App\Domains\Push\SendPushJob;
use App\Domains\Push\WebPushEncryption;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\SendCookTimerJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Push when a step timer of the cook view ends (ADR 0055): planned on the server, replaced or cancelled by the phone.
 */
final class CookTimerPushTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Recipe $recipe;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->recipe = Recipe::query()->create(['appliance' => 'kamado', 'title' => 'Pulled pork', 'scale_by' => 'weight', 'scale_amount' => 1000]);
        $this->recipe->steps()->create(['position' => 1, 'body' => 'Rest the meat.', 'timer_seconds' => 600]);
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
            'keys' => ['p256dh' => Base64Url::encode(WebPushEncryption::publicPoint(WebPushEncryption::newKey())), 'auth' => Base64Url::encode(random_bytes(16))],
        ])->assertCreated();
    }

    public function test_start_plans_a_delayed_job_that_pushes_when_the_timer_ends(): void
    {
        Queue::fake();

        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 600, 'amount' => 1500])
            ->assertOk()->assertJsonPath('data.scheduled', true);

        Queue::assertPushed(SendCookTimerJob::class, fn (SendCookTimerJob $job): bool => $job->delay !== null && $job->path === '/recepten/'.$this->recipe->id.'/koken?s=1&n=1500');

        Queue::fake();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 600])->assertOk();
        $job = $this->lastJob();
        app()->call([$job, 'handle']);
        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $push): bool => $push->message['title'] === 'Timer klaar: Pulled pork' && $push->message['body'] === 'Stap 1: Rest the meat.');
    }

    public function test_pause_reset_and_restart_stop_the_earlier_job(): void
    {
        Queue::fake();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 600])->assertOk();
        $first = $this->lastJob();
        $this->deleteJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1])->assertOk()->assertJsonPath('data.scheduled', false);
        app()->call([$first, 'handle']);
        Queue::assertNotPushed(SendPushJob::class);

        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 300])->assertOk();
        $second = $this->lastJob();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 900])->assertOk();
        app()->call([$second, 'handle']);
        Queue::assertNotPushed(SendPushJob::class);
        app()->call([$this->lastJob(), 'handle']);
        Queue::assertPushed(SendPushJob::class, 1);
    }

    public function test_validation_unknown_step_and_members(): void
    {
        Queue::fake();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1])->assertUnprocessable();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 90000])->assertUnprocessable();
        $this->deleteJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 5])->assertUnprocessable();
        $this->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 9, 'seconds' => 60])->assertNotFound();
        $this->postJson('/api/recipes/timers', ['recipe_id' => '00000000-0000-4000-8000-000000000000', 'position' => 1, 'seconds' => 60])->assertNotFound();
        Queue::assertNothingPushed();

        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->postJson('/api/recipes/timers', ['recipe_id' => $this->recipe->id, 'position' => 1, 'seconds' => 60])->assertForbidden();
    }

    private function lastJob(): SendCookTimerJob
    {
        $pushed = Queue::pushedJobs()[SendCookTimerJob::class] ?? [];
        $job = end($pushed);
        $this->assertIsArray($job);
        $this->assertInstanceOf(SendCookTimerJob::class, $job['job']);

        return $job['job'];
    }
}

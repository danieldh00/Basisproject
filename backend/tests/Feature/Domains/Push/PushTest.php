<?php

namespace Tests\Feature\Domains\Push;

use App\Domains\Push\Base64Url;
use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\PushTopic;
use App\Domains\Push\SendPushJob;
use App\Domains\Push\Vapid;
use App\Domains\Push\WebPushEncryption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Web Push of the mobile app (ADR 0053): subscribing, the push part's rights, and sending.
 */
final class PushTest extends TestCase
{
    use RefreshDatabase;

    private const string ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    /** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
    private function subscription(string $endpoint = self::ENDPOINT): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => Base64Url::encode(WebPushEncryption::publicPoint(WebPushEncryption::newKey())),
                'auth' => Base64Url::encode(random_bytes(16)),
            ],
        ];
    }

    public function test_public_key_is_created_once_and_stored_encrypted(): void
    {
        $first = $this->actingAs($this->owner)->getJson('/api/pwa/push')->assertOk()->json('data.public_key');
        $second = $this->actingAs($this->owner)->getJson('/api/pwa/push')->json('data.public_key');

        $this->assertIsString($first);
        $this->assertSame($first, $second);
        $this->assertSame(65, strlen((string) Base64Url::decode($first)));
        $stored = DB::table('app_settings')->where('key', 'vapid')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('BEGIN', $stored);
    }

    public function test_subscribing_stores_one_row_and_moves_it_when_another_user_signs_in(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $data = $this->subscription();

        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $data)->assertCreated();
        $this->actingAs($member)->postJson('/api/pwa/push/subscriptions', $data)->assertCreated();

        $this->assertSame(1, PushSubscription::query()->count());
        $this->assertSame($member->id, PushSubscription::query()->value('user_id'));
        $this->actingAs($member)->getJson('/api/pwa/push?endpoint='.urlencode(self::ENDPOINT))->assertJsonPath('data.subscribed', true);
        $this->actingAs($this->owner)->getJson('/api/pwa/push?endpoint='.urlencode(self::ENDPOINT))->assertJsonPath('data.subscribed', false);
    }

    public function test_only_known_push_services_and_valid_keys_are_accepted(): void
    {
        foreach (['http://fcm.googleapis.com/x', 'https://evil.example.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.evil.com/x', 'https://user@fcm.googleapis.com/x'] as $endpoint) {
            $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription($endpoint))->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);
        }
        $bad = $this->subscription();
        $bad['keys']['auth'] = 'short';
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $bad)->assertUnprocessable()->assertJsonValidationErrors(['keys.auth']);
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_status_query_is_validated(): void
    {
        $this->actingAs($this->owner)->getJson('/api/pwa/push?endpoint='.str_repeat('a', 1001))->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);
        $this->actingAs($this->owner)->getJson('/api/pwa/push')->assertOk()->assertJsonPath('data.subscribed', false);
    }

    public function test_unsubscribing_removes_only_own_row(): void
    {
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();

        $other = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $this->actingAs($other)->deleteJson('/api/pwa/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();
        $this->assertSame(1, PushSubscription::query()->count());

        $this->actingAs($this->owner)->deleteJson('/api/pwa/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_push_part_off_or_wrong_role_is_refused(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $parts = [];
        foreach (['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push'] as $name) {
            $parts[$name] = ['enabled' => true, 'roles' => ['owner']];
        }
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson('/api/pwa/settings', ['enabled' => true, 'parts' => $parts])->assertOk();
        Cache::flush();

        $this->actingAs($member)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertForbidden();
        $this->actingAs($member)->getJson('/api/pwa/push')->assertForbidden();
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();
    }

    public function test_builder_cannot_subscribe(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->actingAs($builder)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertForbidden();
    }

    public function test_notifier_only_queues_for_a_user_with_a_subscription(): void
    {
        Queue::fake();
        $notifier = app(PushNotifier::class);

        $notifier->notify($this->owner, PushTopic::Questions, 'Titel', 'Tekst', '/meldingen/x', 'tag');
        Queue::assertNothingPushed();

        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();
        $notifier->notify($this->owner, PushTopic::Questions, 'Titel', 'Tekst', '/meldingen/x', 'tag');
        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $job): bool => $job->message['url'] === '/pwa/meldingen/x');
    }

    public function test_a_kind_that_is_switched_off_is_not_sent_and_lists_are_off_by_default(): void
    {
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();
        Queue::fake();
        $notifier = app(PushNotifier::class);

        $notifier->notify($this->owner, PushTopic::Lists, 'Boodschappen', '1 toegevoegd', '/lijstjes/x', 'list-x');
        Queue::assertNothingPushed();

        $this->actingAs($this->owner)->putJson('/api/pwa/push/topics', ['topic' => 'lists', 'enabled' => true])->assertOk();
        $notifier->notify($this->owner, PushTopic::Lists, 'Boodschappen', '1 toegevoegd', '/lijstjes/x', 'list-x');
        Queue::assertPushed(SendPushJob::class, 1);

        $this->actingAs($this->owner)->putJson('/api/pwa/push/topics', ['topic' => 'questions', 'enabled' => false])->assertOk();
        $notifier->notify($this->owner, PushTopic::Questions, 'Open vraag', 'TAK-0001', '/meldingen/x', 'question-x');
        Queue::assertPushed(SendPushJob::class, 1);
    }

    public function test_switches_are_personal_and_follow_the_parts_of_the_user(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $this->actingAs($this->owner)->putJson('/api/pwa/push/topics', ['topic' => 'monitors', 'enabled' => false])->assertOk();

        $this->assertSame(
            ['questions' => true, 'testing' => true, 'mentions' => true, 'new_reports' => true, 'monitors' => false, 'cook_timers' => true, 'lists' => false],
            $this->topics($this->owner),
        );
        // New reports go to the owner, and a member has no recipes by default.
        $this->assertSame(['questions' => true, 'testing' => true, 'mentions' => true, 'monitors' => true, 'lists' => false], $this->topics($member));
        $this->actingAs($member)->putJson('/api/pwa/push/topics', ['topic' => 'new_reports', 'enabled' => true])->assertForbidden();
    }

    public function test_a_recipes_account_can_choose_too(): void
    {
        $cook = User::factory()->recipes()->withTwoFactor()->create(['email' => 'kok@example.com']);
        $this->actingAs($cook)->putJson('/api/pwa/push/topics', ['topic' => 'lists', 'enabled' => true])->assertOk();
        $this->assertSame(['cook_timers' => true, 'lists' => true], $this->topics($cook));
    }

    public function test_switch_input_is_validated_and_a_guest_or_builder_is_refused(): void
    {
        $this->putJson('/api/pwa/push/topics', ['topic' => 'lists', 'enabled' => true])->assertUnauthorized();
        $this->actingAs($this->owner)->putJson('/api/pwa/push/topics', ['topic' => 'nope', 'enabled' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors(['topic', 'enabled']);
        $builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $this->actingAs($builder)->putJson('/api/pwa/push/topics', ['topic' => 'lists', 'enabled' => true])->assertForbidden();
    }

    /** @return array<mixed> */
    private function topics(User $user): array
    {
        $topics = $this->actingAs($user)->getJson('/api/pwa/push')->assertOk()->json('data.topics');
        $this->assertIsArray($topics);

        return array_column($topics, 'enabled', 'topic');
    }

    public function test_job_sends_an_encrypted_vapid_signed_request(): void
    {
        Http::fake([self::ENDPOINT => Http::response('', 201)]);
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();

        app()->call([new SendPushJob($this->owner->id, ['title' => 'Open vraag', 'body' => 'TAK-0001', 'url' => '/pwa/meldingen/x', 'tag' => 't']), 'handle']);

        Http::assertSent(function (Request $request): bool {
            $authorization = $request->header('Authorization')[0] ?? '';
            assert(is_string($authorization));

            return $request->url() === self::ENDPOINT
                && $request->hasHeader('Content-Encoding', 'aes128gcm')
                && str_starts_with($authorization, 'vapid t=')
                && str_contains($authorization, ', k='.app(Vapid::class)->publicKey())
                && ! str_contains($request->body(), 'Open vraag');
        });
    }

    public function test_a_gone_subscription_is_removed(): void
    {
        Http::fake([self::ENDPOINT => Http::response('', 410)]);
        $this->actingAs($this->owner)->postJson('/api/pwa/push/subscriptions', $this->subscription())->assertCreated();

        app()->call([new SendPushJob($this->owner->id, ['title' => 'a', 'body' => 'b', 'url' => '/pwa/', 'tag' => 't']), 'handle']);

        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/pwa/push')->assertUnauthorized();
    }
}

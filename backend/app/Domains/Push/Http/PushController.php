<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\PushPreferences;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\PushTopic;
use App\Domains\Push\Vapid;
use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Push subscriptions of the signed-in user (ADR 0053). Every action first checks that the push part is on for this
 * user's role, whatever header the caller sent.
 */
final class PushController
{
    public function __construct(
        private readonly PwaSettings $settings,
        private readonly Vapid $vapid,
        private readonly PushPreferences $preferences,
    ) {}

    /** The public key to subscribe against, and whether this browser is already subscribed, and the user's switches per kind (ADR 0079). */
    public function show(ShowPushSubscriptionRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $endpoint = $request->validated('endpoint');

        return new JsonResponse(['data' => [
            'public_key' => $this->vapid->publicKey(),
            'subscribed' => is_string($endpoint) && PushSubscription::query()->where('user_id', $user->id)->where('endpoint_hash', PushSubscription::hashOf($endpoint))->exists(),
            'topics' => $this->preferences->of($user),
        ]]);
    }

    /** One switch of the signed-in user. A kind that is not for this user is refused like a part that is off. */
    public function updateTopic(UpdatePushTopicRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $topic = PushTopic::from($request->string('topic')->toString());
        abort_unless($topic->isFor($user, $this->settings), 403, __('pwa.part_off'));
        $this->preferences->set($user, $topic, $request->boolean('enabled'));

        return new JsonResponse(['data' => ['topics' => $this->preferences->of($user)]]);
    }

    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $user = $this->user($request);
        /** @var array{endpoint: string, keys: array{p256dh: string, auth: string}} $data */
        $data = $request->validated();
        $hash = PushSubscription::hashOf($data['endpoint']);

        // Same endpoint again (the browser renews it, or another user signed in on this phone): the row moves to this
        // user. One statement, so two simultaneous sign-ups on one endpoint cannot collide.
        $now = now();
        PushSubscription::query()->upsert(
            [[
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'endpoint_hash' => $hash,
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['endpoint_hash'],
            ['user_id', 'endpoint', 'p256dh', 'auth', 'user_agent', 'updated_at'],
        );

        return new JsonResponse(['data' => ['subscribed' => true]], 201);
    }

    public function destroy(DestroyPushSubscriptionRequest $request): Response
    {
        $user = $this->user($request);
        PushSubscription::query()->where('user_id', $user->id)->where('endpoint_hash', PushSubscription::hashOf($request->string('endpoint')->toString()))->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->settings->allows($user, PwaPart::Push), 403, __('pwa.part_off'));

        return $user;
    }
}

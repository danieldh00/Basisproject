<?php

namespace Tests\Feature\Domains\Push;

use App\Domains\Push\PushSubscription;
use App\Models\User;

/** A device with push switched on, for tests about what ends it. */
final class PushTestSubscription
{
    public static function of(User $user, string $endpoint): PushSubscription
    {
        return PushSubscription::query()->create([
            'user_id' => $user->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashOf($endpoint), 'p256dh' => 'key', 'auth' => 'auth',
        ]);
    }
}

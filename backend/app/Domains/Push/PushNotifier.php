<?php

namespace App\Domains\Push;

use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one call other domains use to push to someone (ADR 0053). Only a user the owner has given the push part (module
 * on, part on, role linked), who also has a subscription and wants this kind of push (PushTopic, ADR 0079) gets a job.
 */
final class PushNotifier
{
    public function __construct(private readonly PwaSettings $settings, private readonly PushPreferences $preferences) {}

    /**
     * Every device of the user stops getting push messages, for example when the account is blocked.
     *
     * @param  string|null  $except  endpoint of the browser that asks for it, which keeps its messages
     */
    public function forget(User $user, ?string $except = null): void
    {
        PushSubscription::query()->where('user_id', $user->id)
            ->when($except !== null, static fn (Builder $query): Builder => $query->where('endpoint_hash', '!=', PushSubscription::hashOf((string) $except)))
            ->delete();
    }

    /**
     * @param  string  $path  app path under /pwa, for example `/meldingen/<id>`
     * @param  string  $tag  same tag = replaces the earlier notification on the phone
     */
    public function notify(User $user, PushTopic $topic, string $title, string $body, string $path, string $tag): void
    {
        if ($user->blocked_at !== null || ! $this->settings->allows($user, PwaPart::Push)) {
            return;
        }
        if (! PushSubscription::query()->where('user_id', $user->id)->exists() || ! $this->preferences->wants($user, $topic)) {
            return;
        }
        SendPushJob::dispatch($user->id, [
            'title' => mb_substr($title, 0, 100),
            'body' => mb_substr($body, 0, 200),
            'url' => '/pwa'.$path,
            'tag' => $tag,
        ]);
    }
}

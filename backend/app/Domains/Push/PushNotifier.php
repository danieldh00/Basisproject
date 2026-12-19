<?php

namespace App\Domains\Push;

use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;

/**
 * The one call other domains use to push to someone (ADR 0053). Only a user the owner has given the push part (module
 * on, part on, role linked) who also has a subscription gets a job; everyone else costs one cheap query.
 */
final class PushNotifier
{
    public function __construct(private readonly PwaSettings $settings) {}

    /**
     * @param  string  $path  app path under /pwa, for example `/meldingen/<id>`
     * @param  string  $tag  same tag = replaces the earlier notification on the phone
     */
    public function notify(User $user, string $title, string $body, string $path, string $tag): void
    {
        if ($user->blocked_at !== null || ! $this->settings->allows($user, PwaPart::Push)) {
            return;
        }
        if (! PushSubscription::query()->where('user_id', $user->id)->exists()) {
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

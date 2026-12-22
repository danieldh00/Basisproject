<?php

namespace App\Domains\Push;

use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Which kinds of push a user wants (ADR 0079). Only a choice the user made is stored; everything else follows
 * PushTopic::enabledByDefault(), so a new topic works without a migration. Per account, for all their phones.
 */
final class PushPreferences
{
    public function __construct(private readonly PwaSettings $settings) {}

    public function wants(User $user, PushTopic $topic): bool
    {
        $stored = DB::table('push_preferences')->where('user_id', $user->id)->where('topic', $topic->value)->value('enabled');

        return is_bool($stored) ? $stored : $topic->enabledByDefault();
    }

    /**
     * The switches to show this user, in the order of PushTopic.
     *
     * @return list<array{topic: string, enabled: bool}>
     */
    public function of(User $user): array
    {
        $stored = DB::table('push_preferences')->where('user_id', $user->id)->pluck('enabled', 'topic');
        $result = [];
        foreach (PushTopic::cases() as $topic) {
            if ($topic->isFor($user, $this->settings)) {
                $enabled = $stored->get($topic->value);
                $result[] = ['topic' => $topic->value, 'enabled' => is_bool($enabled) ? $enabled : $topic->enabledByDefault()];
            }
        }

        return $result;
    }

    public function set(User $user, PushTopic $topic, bool $enabled): void
    {
        $now = now();
        DB::table('push_preferences')->upsert(
            [['id' => (string) Str::uuid7(), 'user_id' => $user->id, 'topic' => $topic->value, 'enabled' => $enabled, 'created_at' => $now, 'updated_at' => $now]],
            ['user_id', 'topic'],
            ['enabled', 'updated_at'],
        );
    }
}

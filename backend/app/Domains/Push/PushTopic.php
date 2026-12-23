<?php

namespace App\Domains\Push;

use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Domains\Team\UserRole;
use App\Models\User;

/**
 * The kinds of push notification a user can switch on or off for themselves (ADR 0079). Every push names its topic, so
 * a new kind of notification cannot be added without a switch.
 */
enum PushTopic: string
{
    case Questions = 'questions';
    case Testing = 'testing';
    case Mentions = 'mentions';
    case NewReports = 'new_reports';
    case Monitors = 'monitors';
    case CookTimers = 'cook_timers';
    case Lists = 'lists';

    /** Used until the user chooses. Lists are off: on a shared list every added item would be a notification. */
    public function enabledByDefault(): bool
    {
        return $this !== self::Lists;
    }

    /** Whether the switch makes sense for this user: only kinds of a part they can open; new reports go to the owner. */
    public function isFor(User $user, PwaSettings $settings): bool
    {
        if ($this === self::NewReports && $user->role !== UserRole::Owner) {
            return false;
        }

        return $settings->allows($user, match ($this) {
            self::Questions, self::Testing, self::Mentions, self::NewReports => PwaPart::Reports,
            self::Monitors => PwaPart::Projects,
            self::CookTimers => PwaPart::Recipes,
            self::Lists => PwaPart::Lists,
        });
    }
}

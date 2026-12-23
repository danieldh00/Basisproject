<?php

namespace App\Domains\House;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Lets the owner's own Claude place one room file without a browser session (ADR 0093). A ticket belongs to one owner and
 * one revision, lasts minutes and is only kept as a hash. It opens the upload of that file and nothing else.
 */
final class HouseRoomTicket
{
    public const int MINUTES = 15;

    public const string HEADER = 'X-House-Room-Ticket';

    public function issue(User $owner, string $revision): string
    {
        $ticket = Str::random(64);
        Cache::put(self::key($ticket), ['user' => $owner->id, 'revision' => $revision], now()->addMinutes(self::MINUTES));

        return $ticket;
    }

    /** The owner who asked for this upload, or null when the ticket is unknown, too old or for another file. */
    public function owner(string $ticket, string $revision): ?User
    {
        $kept = $ticket === '' ? null : Cache::get(self::key($ticket));
        if (! is_array($kept) || ! is_string($kept['user'] ?? null) || ($kept['revision'] ?? null) !== $revision) {
            return null;
        }
        // Asked again on every part: the account may have been blocked since the ticket was given.
        $user = User::query()->select(['id', 'role', 'blocked_at'])->whereKey($kept['user'])->first();

        return $user !== null && $user->blocked_at === null && $user->isOwner() ? $user : null;
    }

    public function spend(string $ticket): void
    {
        Cache::forget(self::key($ticket));
    }

    private static function key(string $ticket): string
    {
        return 'house.room-ticket.'.hash('sha256', $ticket);
    }
}

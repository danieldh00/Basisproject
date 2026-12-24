<?php

namespace App\Domains\House;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Lets the owner's own Claude place one room file without a browser session (ADR 0093). A ticket belongs to one owner,
 * one room and one revision, lasts minutes and is only kept as a hash. It opens the upload of that file and nothing else.
 * A ticket for a package of light (ADR 0103) does not open the upload of a room, and the other way round.
 */
final class HouseRoomTicket
{
    public const int MINUTES = 15;

    public const string HEADER = 'X-House-Room-Ticket';

    /** @param array{base: string, parts: int}|null $light the room it is for and the number of parts, for a package of light */
    public function issue(User $owner, string $room, int $level, string $revision, ?array $light = null): string
    {
        $ticket = Str::random(64);
        Cache::put(self::key($ticket), ['user' => $owner->id, 'room' => $room, 'level' => $level, 'revision' => $revision, 'light' => $light], now()->addMinutes(self::MINUTES));

        return $ticket;
    }

    /**
     * Who asked for this upload and for which room, or null when the ticket is unknown, too old or for another file.
     *
     * @return array{owner: User, room: string, level: int, light: array{base: string, parts: int}|null}|null
     */
    public function open(string $ticket, string $revision, bool $light = false): ?array
    {
        $kept = $ticket === '' ? null : Cache::get(self::key($ticket));
        if (! is_array($kept) || ! is_string($kept['user'] ?? null) || ! is_string($kept['room'] ?? null) || ! is_int($kept['level'] ?? null) || ($kept['revision'] ?? null) !== $revision) {
            return null;
        }
        $package = $kept['light'] ?? null;
        $package = is_array($package) && is_string($package['base'] ?? null) && is_int($package['parts'] ?? null) ? ['base' => $package['base'], 'parts' => $package['parts']] : null;
        if (($package !== null) !== $light) {
            return null;
        }
        // Asked again on every part: the account may have been blocked since the ticket was given.
        $user = User::query()->select(['id', 'role', 'blocked_at'])->whereKey($kept['user'])->first();

        return $user !== null && $user->blocked_at === null && $user->isOwner() ? ['owner' => $user, 'room' => $kept['room'], 'level' => $kept['level'], 'light' => $package] : null;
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

<?php

namespace App\Domains\House;

use Illuminate\Support\Facades\Cache;

/**
 * Whether someone has the house page open (ADR 0077). The page asks for the live value every two seconds; the listener
 * only calls Home Assistant while that happened recently, so a closed page costs nothing.
 */
final class HouseWatch
{
    private const string KEY = 'house:watched_at';

    private const int WATCHED_SECONDS = 30;

    /** Writes at most once per ten seconds. */
    public static function touch(): void
    {
        if (now()->getTimestamp() - self::last() >= 10) {
            Cache::put(self::KEY, now()->getTimestamp(), self::WATCHED_SECONDS * 2);
        }
    }

    public static function active(): bool
    {
        return now()->getTimestamp() - self::last() < self::WATCHED_SECONDS;
    }

    private static function last(): int
    {
        $value = Cache::get(self::KEY);

        return is_numeric($value) ? (int) $value : 0;
    }
}

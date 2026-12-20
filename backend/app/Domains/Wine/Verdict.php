<?php

namespace App\Domains\Wine;

/** The owner's verdict on a wine he drank: three plain answers, no wine vocabulary needed (ADR 0066). */
enum Verdict: string
{
    case Liked = 'liked';
    case Ok = 'ok';
    case Disliked = 'disliked';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

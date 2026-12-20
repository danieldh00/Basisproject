<?php

namespace App\Domains\Wine;

/** Plain words the owner can tick for what stood out in a wine (ADR 0066). */
enum Impression: string
{
    case Fruity = 'fruity';
    case Soft = 'soft';
    case Light = 'light';
    case Full = 'full';
    case Sharp = 'sharp';
    case Bitter = 'bitter';
    case Sweet = 'sweet';
    case Dry = 'dry';
    case Woody = 'woody';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

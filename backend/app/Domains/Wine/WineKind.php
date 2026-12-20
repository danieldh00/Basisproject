<?php

namespace App\Domains\Wine;

/** The kind of wine (ADR 0066). */
enum WineKind: string
{
    case Red = 'red';
    case White = 'white';
    case Rose = 'rose';
    case Sparkling = 'sparkling';
    case Orange = 'orange';
    case Dessert = 'dessert';
    case Fortified = 'fortified';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

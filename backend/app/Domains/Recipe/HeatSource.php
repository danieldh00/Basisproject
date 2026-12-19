<?php

namespace App\Domains\Recipe;

/**
 * What heats a pan recipe (ADR 0054): the heat levels of the steps only mean something for one source. A ceramic hob
 * goes up to level 9 in this household; the other sources have no fixed maximum, so level 1 to 9 is the only check.
 */
enum HeatSource: string
{
    case Ceramic = 'ceramic';
    case Induction = 'induction';
    case Gas = 'gas';
    case Electric = 'electric';
    case Oven = 'oven';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

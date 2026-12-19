<?php

namespace App\Domains\Recipe;

/**
 * The cooking device a recipe is for (ADR 0054). Sauces are a group of their own: they are not tied to one device.
 */
enum Appliance: string
{
    case Kamado = 'kamado';
    case InstantPotPro = 'instant_pot_pro';
    case LeCreuset = 'le_creuset';
    case StainlessPan = 'stainless_pan';
    case Sauce = 'sauce';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

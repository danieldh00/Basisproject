<?php

namespace App\Domains\Lists;

/**
 * How an item reads on a list (ported from the Lijstjes add-on, ADR 0073): "Ui (2 stuks)", "Varkensschouder (2,4 kg)".
 * The product first, the amount in brackets behind it, so a list stays readable and the same product is found again
 * whatever the amount.
 */
final class ItemText
{
    private const array FRACTIONS = ['0.25' => '1/4', '0.5' => '1/2', '0.75' => '3/4', '0.33' => '1/3', '0.67' => '2/3'];

    /** "2", "1/2", "1 1/2", "2,4": never "2.0", and a decimal comma as usual in Dutch. */
    public static function quantity(float $quantity): string
    {
        if ($quantity <= 0) {
            return '';
        }
        if (floor($quantity) === $quantity) {
            return (string) (int) $quantity;
        }
        $rounded = round($quantity, 2);
        $key = (string) $rounded;
        if (isset(self::FRACTIONS[$key])) {
            return self::FRACTIONS[$key];
        }
        $whole = floor($rounded);
        $rest = (string) round($rounded - $whole, 2);
        if ($whole > 0 && isset(self::FRACTIONS[$rest])) {
            return ((int) $whole).' '.self::FRACTIONS[$rest];
        }

        return str_replace('.', ',', $key);
    }

    /** "Gehakt (500 g)", or null when there is no name. */
    public static function item(string $name, ?float $quantity, ?string $unit): ?string
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $amount = trim(implode(' ', array_filter([$quantity !== null ? self::quantity($quantity) : '', (string) $unit])));

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1).($amount !== '' ? " ({$amount})" : '');
    }

    /** The name without the amount in brackets, lowercase: "Gehakt (500 g)" -> "gehakt". Finds the same product again. */
    public static function key(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s*\([^()]*\)\s*$/u', '', $text)));
    }
}

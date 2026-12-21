<?php

declare(strict_types=1);

namespace App\Domains\Lists;

/** Typed reads of loosely typed values (query-builder rows, decoded JSON). */
final class Cast
{
    public static function string(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * @param  array<mixed>  $row
     * @return array<string, mixed>
     */
    public static function map(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}

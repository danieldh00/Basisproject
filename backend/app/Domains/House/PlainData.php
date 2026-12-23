<?php

namespace App\Domains\House;

/** Whether an uploaded file is nothing but nested lists of short texts, booleans and numbers in metres (ADR 0078). */
final class PlainData
{
    public const int MAX_BYTES = 512 * 1024;

    private const int MAX_DEPTH = 10;

    /** The longest list is the furniture of one level; the page accepts as many (`items` in `schema.ts`). */
    private const int MAX_ITEMS = 600;

    public static function check(mixed $value, int $depth = 0): bool
    {
        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH || count($value) > self::MAX_ITEMS) {
                return false;
            }
            foreach ($value as $key => $item) {
                if ((is_string($key) && preg_match('/\A[A-Za-z0-9-]{1,40}\z/', $key) !== 1) || ! self::check($item, $depth + 1)) {
                    return false;
                }
            }

            return true;
        }

        return match (true) {
            is_string($value) => mb_strlen($value) <= 200,
            is_int($value), is_float($value) => abs($value) <= 400,
            default => is_bool($value),
        };
    }
}

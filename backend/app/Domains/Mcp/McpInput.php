<?php

namespace App\Domains\Mcp;

/**
 * Typed reads from validated tool arguments (the validator returns array<string, mixed>).
 */
final class McpInput
{
    /**
     * @param  array<string, mixed>  $input
     */
    public static function string(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        return is_string($value) ? trim($value) : null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function int(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;

        // JSON may carry a whole number as 50.0; the `integer` rule accepts that, so read it as 50 too.
        $whole = is_float($value) && floor($value) === $value;

        return is_int($value) || $whole || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }
}

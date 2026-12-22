<?php

namespace App\Domains\House;

/**
 * Points at one part of the house file: keys and list positions with dots between them, such as `levels.0.rooms.2.name`
 * (ADR 0081).
 */
final class HousePath
{
    /**
     * @param  array<array-key, mixed>  $file
     * @return array{found: bool, value: mixed}
     */
    public static function read(array $file, string $path): array
    {
        $value = $file;
        foreach (self::steps($path) as $step) {
            if (! is_array($value) || ! array_key_exists($step, $value)) {
                return ['found' => false, 'value' => null];
            }
            $value = $value[$step];
        }

        return ['found' => true, 'value' => $value];
    }

    /**
     * The file with one part set. A list takes a new item only right after its last one. Null when the path leads nowhere.
     *
     * @param  array<array-key, mixed>  $file
     * @return array<array-key, mixed>|null
     */
    public static function set(array $file, string $path, mixed $value): ?array
    {
        return self::change($file, self::steps($path), static function (array $parent, string $key) use ($value): ?array {
            if (array_is_list($parent) && $parent !== [] && ! array_key_exists($key, $parent) && $key !== (string) count($parent)) {
                return null;
            }
            $parent[$key] = $value;

            return $parent;
        });
    }

    /**
     * The file without one part; the items after it in a list move up. Null when the part is not there.
     *
     * @param  array<array-key, mixed>  $file
     * @return array<array-key, mixed>|null
     */
    public static function remove(array $file, string $path): ?array
    {
        return self::change($file, self::steps($path), static function (array $parent, string $key): ?array {
            if (! array_key_exists($key, $parent)) {
                return null;
            }
            $list = array_is_list($parent);
            unset($parent[$key]);

            return $list ? array_values($parent) : $parent;
        });
    }

    /**
     * @return non-empty-list<string>
     */
    private static function steps(string $path): array
    {
        return explode('.', $path);
    }

    /**
     * @param  array<array-key, mixed>  $part
     * @param  non-empty-list<string>  $steps
     * @param  callable(array<array-key, mixed>, string): (array<array-key, mixed>|null)  $change
     * @return array<array-key, mixed>|null
     */
    private static function change(array $part, array $steps, callable $change): ?array
    {
        $key = $steps[0];
        $rest = array_slice($steps, 1);
        if ($rest === []) {
            return $change($part, $key);
        }
        $child = $part[$key] ?? null;
        $changed = is_array($child) ? self::change($child, $rest, $change) : null;
        if ($changed === null) {
            return null;
        }
        $part[$key] = $changed;

        return $part;
    }
}

<?php

namespace App\Domains\House;

/**
 * Turns the recorded states of Home Assistant into short rows: only what the page draws, and only when it changed.
 */
final class HouseDayLog
{
    private const int MOST = 1500;

    /**
     * @return list<array<string, int|float|string>> `at` in seconds since 1970
     */
    public static function weather(mixed $rows, HouseDay $day): array
    {
        $kept = [];
        foreach (self::rows($rows, $day) as [$at, $state, $attributes]) {
            $sample = ['condition' => mb_substr($state, 0, 40)];
            foreach (['temperature' => 'temperature', 'humidity' => 'humidity', 'wind' => 'wind_speed', 'bearing' => 'wind_bearing', 'clouds' => 'cloud_coverage'] as $name => $key) {
                $value = $attributes[$key] ?? null;
                if (is_int($value) || is_float($value)) {
                    $sample[$name] = $value;
                }
            }
            $last = $kept === [] ? null : array_diff_key($kept[count($kept) - 1], ['at' => 0]);
            // The same weather is noted again now and then, so the page can tell it from a gap.
            if ($last !== $sample || $at - $kept[count($kept) - 1]['at'] >= 3000) {
                $kept[] = ['at' => $at, ...$sample];
            }
        }

        return $kept;
    }

    /**
     * @return list<array{int, bool, int|null, int|null, list<int>|null}> time, on, brightness (0-255), colour temperature and colour
     */
    public static function lamp(mixed $rows, HouseDay $day): array
    {
        $kept = [];
        foreach (self::rows($rows, $day, true) as [$at, $state, $attributes]) {
            // Unknown is not off: the page shows that it does not know.
            if (! in_array($state, ['on', 'off'], true)) {
                continue;
            }
            $on = $state === 'on';
            $number = static fn (string $key): ?int => $on && is_numeric($attributes[$key] ?? null) ? (int) $attributes[$key] : null;
            $colour = $attributes['rgb_color'] ?? null;
            $row = [$at, $on, $number('brightness'), $number('color_temp_kelvin'), $on && is_array($colour) && count($colour) === 3
                ? array_map(static fn (mixed $part): int => is_numeric($part) ? max(0, min(255, (int) $part)) : 0, array_values($colour)) : null];
            if ($kept === [] || array_slice($kept[count($kept) - 1], 1) !== array_slice($row, 1)) {
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * Only whether somebody was at home, never where else.
     *
     * @return list<array{int, bool}> time, at home
     */
    public static function person(mixed $rows, HouseDay $day): array
    {
        $kept = [];
        foreach (self::rows($rows, $day) as [$at, $state]) {
            $home = $state === 'home';
            if ($kept === [] || $kept[count($kept) - 1][1] !== $home) {
                $kept[] = [$at, $home];
            }
        }

        return $kept;
    }

    /**
     * @return list<array{int, string, array<array-key, mixed>}>
     */
    private static function rows(mixed $rows, HouseDay $day, bool $sparse = false): array
    {
        $clean = [];
        foreach (array_slice(is_array($rows) ? array_values($rows) : [], 0, self::MOST) as $row) {
            $state = is_array($row) ? ($row['s'] ?? null) : null;
            $time = is_array($row) ? ($row['lu'] ?? null) : null;
            if (! is_array($row) || ! is_string($state) || ! is_numeric($time) || (! $sparse && in_array($state, ['unknown', 'unavailable'], true))) {
                continue;
            }
            $clean[] = [max($day->start->getTimestamp(), (int) $time), $state, is_array($row['a'] ?? null) ? $row['a'] : []];
        }

        return $clean;
    }
}

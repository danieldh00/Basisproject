<?php

namespace App\Domains\House;

/**
 * What the page may switch, and how (ADR 0081). A kind of device that is not named here has no button and the server
 * refuses every command for it: food spoils in a fridge without power, and the server runs this very dashboard.
 *
 * @phpstan-type Plan array{service: string, data: array<string, mixed>, expect: array<string, mixed>}
 */
final class HouseControl
{
    public const string DIRECT = 'direct';

    /** Only after the user has said yes to a question. */
    public const string CONFIRM = 'confirm';

    public const array ACTIONS = ['power', 'brightness', 'warmth', 'colour', 'temperature', 'mode', 'run'];

    private const array RULES = [
        'lamp' => self::DIRECT, 'ceiling-lamp' => self::DIRECT, 'outdoor-lamp' => self::DIRECT, 'wall-switch' => self::DIRECT, 'plug' => self::DIRECT,
        'thermostat' => self::DIRECT, 'fryer' => self::CONFIRM, 'automation' => self::CONFIRM, 'script' => self::CONFIRM,
    ];

    /** A plug with something behind it that gets hot, or that must not start unseen. */
    private const string DANGER = '/kachel|heater|verwarming|strijk|kook|grill|fryer|oven|waterkoker|kettle|pomp|pump|\bdeur|\bpoort|garage|laad|charger/';

    /** A plug that would cut off the page itself or something that has to stay on. */
    private const string NEVER = '/router|modem|netwerk|network|internet|\bswitch\b|server|\bnas\b|vries|koel|fridge|freezer|alarm|beademing|aquarium/';

    private const array COLOUR_MODES = ['hs', 'xy', 'rgb', 'rgbw', 'rgbww'];

    public static function rule(string $kind, string $name): ?string
    {
        $lower = mb_strtolower($name);

        return match (true) {
            $kind === 'plug' && preg_match(self::NEVER, $lower) === 1 => null,
            $kind === 'plug' && preg_match(self::DANGER, $lower) === 1 => self::CONFIRM,
            default => self::RULES[$kind] ?? null,
        };
    }

    /**
     * The call that belongs to an action, and what Home Assistant has to say afterwards. Null when this entity cannot do
     * it or the value is outside what the device takes.
     *
     * @param  array<array-key, mixed>  $attributes  of the state read last
     * @return Plan|null
     */
    public static function plan(string $entity, array $attributes, string $action, mixed $value): ?array
    {
        $domain = strstr($entity, '.', true);
        if ($action === 'power' && is_bool($value) && in_array($domain, ['light', 'switch', 'automation'], true)) {
            return self::call($domain.($value ? '.turn_on' : '.turn_off'), [], ['state' => $value ? 'on' : 'off']);
        }
        if ($action === 'run' && $value === true && $domain === 'script') {
            return self::call('script.turn_on', [], []);
        }

        return match ($domain) {
            'light' => self::light($attributes, $action, $value),
            'climate' => self::climate($attributes, $action, $value),
            default => null,
        };
    }

    /**
     * Whether the state Home Assistant reports now is the one that was asked for. Lamps round what they are told.
     *
     * @param  array<array-key, mixed>  $expect
     * @param  array<array-key, mixed>  $state
     */
    public static function reached(array $expect, array $state): bool
    {
        $attributes = is_array($state['attributes'] ?? null) ? $state['attributes'] : [];
        if (isset($expect['state']) && ($state['state'] ?? null) !== $expect['state']) {
            return false;
        }
        foreach (['brightness' => 4, 'color_temp_kelvin' => 120, 'temperature' => 0.051] as $key => $margin) {
            if (isset($expect[$key]) && ! self::near($attributes[$key] ?? null, $expect[$key], $margin)) {
                return false;
            }
        }
        foreach (is_array($expect['rgb_color'] ?? null) ? $expect['rgb_color'] : [] as $i => $part) {
            if (! self::near(is_array($attributes['rgb_color'] ?? null) ? ($attributes['rgb_color'][$i] ?? null) : null, $part, 45)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @return Plan|null
     */
    private static function light(array $attributes, string $action, mixed $value): ?array
    {
        $modes = array_filter(is_array($attributes['supported_color_modes'] ?? null) ? $attributes['supported_color_modes'] : [], is_string(...));
        if ($action === 'brightness' && array_diff($modes, ['onoff', 'unknown']) !== [] && is_int($value) && $value >= 1 && $value <= 100) {
            return self::call('light.turn_on', ['brightness_pct' => $value], ['state' => 'on', 'brightness' => (int) round($value * 2.55)]);
        }
        if ($action === 'warmth' && in_array('color_temp', $modes, true) && is_int($value) && self::within($value, $attributes['min_color_temp_kelvin'] ?? 2000, $attributes['max_color_temp_kelvin'] ?? 6500)) {
            return self::call('light.turn_on', ['color_temp_kelvin' => $value], ['state' => 'on', 'color_temp_kelvin' => $value]);
        }
        if ($action === 'colour' && array_intersect(self::COLOUR_MODES, $modes) !== [] && is_array($value) && array_is_list($value) && count($value) === 3) {
            $parts = array_filter($value, static fn (mixed $part): bool => is_int($part) && $part >= 0 && $part <= 255);

            return count($parts) === 3 ? self::call('light.turn_on', ['rgb_color' => $parts], ['state' => 'on', 'rgb_color' => $parts]) : null;
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     * @return Plan|null
     */
    private static function climate(array $attributes, string $action, mixed $value): ?array
    {
        if ($action === 'temperature' && (is_int($value) || is_float($value)) && self::within($value, $attributes['min_temp'] ?? 7, $attributes['max_temp'] ?? 35)) {
            $goal = round((float) $value, 1);

            return self::call('climate.set_temperature', ['temperature' => $goal], ['temperature' => $goal]);
        }
        $modes = is_array($attributes['hvac_modes'] ?? null) ? $attributes['hvac_modes'] : [];
        if ($action === 'mode' && is_string($value) && in_array($value, $modes, true)) {
            return self::call('climate.set_hvac_mode', ['hvac_mode' => $value], ['state' => $value]);
        }

        return null;
    }

    private static function within(int|float $value, mixed $low, mixed $high): bool
    {
        return is_numeric($low) && is_numeric($high) && $value >= $low && $value <= $high;
    }

    private static function near(mixed $value, mixed $goal, int|float $margin): bool
    {
        return is_numeric($value) && is_numeric($goal) && abs($value - $goal) <= $margin;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $expect
     * @return Plan
     */
    private static function call(string $service, array $data, array $expect): array
    {
        return ['service' => $service, 'data' => $data, 'expect' => $expect];
    }
}

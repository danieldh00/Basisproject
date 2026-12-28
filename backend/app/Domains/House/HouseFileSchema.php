<?php

namespace App\Domains\House;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Checks a house file with the rules of the page itself (ADR 0078), so that what is saved here can also be drawn. The
 * rules are a JSON Schema written from `frontend/src/huis/model/schema.ts`; a test there fails when the two differ, and
 * `npx vitest run src/huis/__tests__/schema-file.spec.ts -u` writes it again. Only the words that schema uses are known here.
 */
final class HouseFileSchema
{
    private const int MAX_PROBLEMS = 5;

    /** @var list<string> */
    private array $problems = [];

    /** @var list<string> */
    private array $unknown = [];

    private function __construct() {}

    /**
     * What the page would refuse, and the parts it does not know and leaves out.
     *
     * @return array{problems: list<string>, unknown: list<string>}
     */
    public static function check(mixed $content): array
    {
        $schema = json_decode(File::get(resource_path('house/house-file.schema.json')), true);
        if (! is_array($schema)) {
            throw new RuntimeException('The schema of the house file cannot be read.');
        }
        $check = new self;
        $check->value($content, $schema, '');

        return ['problems' => array_slice($check->problems, 0, self::MAX_PROBLEMS), 'unknown' => array_slice($check->unknown, 0, self::MAX_PROBLEMS)];
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function value(mixed $value, array $schema, string $path): void
    {
        if (array_key_exists('const', $schema)) {
            $this->unless($value === $schema['const'], $path, 'must be '.json_encode($schema['const']));

            return;
        }
        if (is_array($schema['enum'] ?? null)) {
            $this->unless(in_array($value, $schema['enum'], true), $path, 'must be one of: '.implode(', ', array_filter($schema['enum'], is_string(...))));

            return;
        }
        match ($schema['type'] ?? null) {
            'object' => $this->object($value, $schema, $path),
            'array' => $this->list($value, $schema, $path),
            'number', 'integer' => $this->number($value, $schema, $path),
            'string' => $this->text($value, $schema, $path),
            'boolean' => $this->unless(is_bool($value), $path, 'must be true or false'),
            default => throw new RuntimeException("The schema of the house file has an unknown rule at \"$path\"."),
        };
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function object(mixed $value, array $schema, string $path): void
    {
        // PHP keeps an empty object as an empty list; the page reads both the same way.
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->unless(false, $path, 'must be an object');

            return;
        }
        foreach (self::part($schema, 'required') as $key) {
            $this->unless(is_string($key) && array_key_exists($key, $value), $path, 'needs '.json_encode($key));
        }
        $known = self::part($schema, 'properties');
        $names = self::part($schema, 'propertyNames');
        $others = self::part($schema, 'additionalProperties');
        foreach ($value as $key => $item) {
            $at = $path === '' ? (string) $key : "$path.$key";
            if (is_array($known[$key] ?? null)) {
                $this->value($item, $known[$key], $at);
            } elseif ($others === []) {
                $this->unknown[] = $at;
            } else {
                if ($names !== []) {
                    $this->value((string) $key, $names, $at);
                }
                $this->value($item, $others, $at);
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function list(mixed $value, array $schema, string $path): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->unless(false, $path, 'must be a list');

            return;
        }
        $fixed = self::part($schema, 'prefixItems');
        $this->between(count($value), $schema['minItems'] ?? null, $schema['maxItems'] ?? null, $path, 'items');
        $each = self::part($schema, 'items');
        foreach ($value as $i => $item) {
            $rule = $fixed[$i] ?? $each;
            if (is_array($rule) && $rule !== []) {
                $this->value($item, $rule, "$path.$i");
            }
        }
        if (($schema['x-ascending'] ?? false) === true && count($value) === 2) {
            $this->unless($value[1] > $value[0], $path, 'must go from small to large');
        }
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function number(mixed $value, array $schema, string $path): void
    {
        $whole = is_int($value) || (is_float($value) && floor($value) === $value);
        if ((! is_int($value) && ! is_float($value)) || ($schema['type'] === 'integer' && ! $whole)) {
            $this->unless(false, $path, $schema['type'] === 'integer' ? 'must be a whole number' : 'must be a number');

            return;
        }
        $this->between($value, $schema['minimum'] ?? null, $schema['maximum'] ?? null, $path);
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    private function text(mixed $value, array $schema, string $path): void
    {
        if (! is_string($value)) {
            $this->unless(false, $path, 'must be a text');

            return;
        }
        $this->between(mb_strlen($value), $schema['minLength'] ?? null, $schema['maxLength'] ?? null, $path, 'characters');
        $pattern = $schema['pattern'] ?? null;
        if (is_string($pattern)) {
            $this->unless(preg_match('~'.str_replace('~', '\~', $pattern).'~Du', $value) === 1, $path, "must match $pattern");
        }
    }

    private function between(int|float $value, mixed $least, mixed $most, string $path, string $what = ''): void
    {
        if (is_numeric($least)) {
            $this->unless($value >= $least, $path, trim("must be at least $least $what"));
        }
        if (is_numeric($most)) {
            $this->unless($value <= $most, $path, trim("must be at most $most $what"));
        }
    }

    private function unless(bool $right, string $path, string $problem): void
    {
        if (! $right) {
            $this->problems[] = ($path === '' ? 'the file' : $path).' '.$problem;
        }
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array<array-key, mixed>
     */
    private static function part(array $schema, string $word): array
    {
        return is_array($schema[$word] ?? null) ? $schema[$word] : [];
    }
}

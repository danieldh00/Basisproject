<?php

namespace App\Domains\ExternalSource;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use JsonException;
use stdClass;

/**
 * The field values of a record as JSON. A value inside a field keeps its own shape: an object stays an object (stdClass)
 * and a list a list. PHP arrays would turn {} and {"0": "a"} into lists, and the next write would send that to the source.
 *
 * @implements CastsAttributes<array<string, mixed>|null, array<string, mixed>|null>
 */
final class FieldValues implements CastsAttributes
{
    /**
     * An object as an array of its own keys, with the values as they are; null when it is not an object.
     *
     * @return array<string, mixed>|null
     */
    public static function of(mixed $object): ?array
    {
        if (! $object instanceof stdClass) {
            return null;
        }
        /** @var array<string, mixed> $values */
        $values = (array) $object;

        return $values;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return is_string($value) ? self::of(json_decode($value)) ?? [] : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws JsonException
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return is_array($value) ? json_encode((object) $value, JSON_THROW_ON_ERROR) : null;
    }
}

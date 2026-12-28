<?php

namespace App\Domains\ExternalSource\Changes;

use App\Domains\ExternalSource\Client\FieldType;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\FieldValues;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates record data against the collection's /meta description, before anything is queued (ADR 0018).
 * Only editable fields are sent; unknown keys are a 422, read-only fields are ignored (the form may send the whole
 * record). The source validates again; this check gives the owner an immediate Dutch error.
 */
final class RecordRules
{
    /** Largest JSON value per field we accept from the form. */
    private const int MAX_JSON_BYTES = 100000;

    /**
     * Returns the editable fields of $data, merged over $current (for an update). A create is validated as a whole,
     * an update only on the fields that differ from $current.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $current  the mirrored record (update) or [] (create)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(ExternalCollection $collection, array $data, array $current = []): array
    {
        $fields = [];
        foreach ($collection->fields() as $field) {
            if (is_string($field['name'] ?? null)) {
                $fields[$field['name']] = $field;
            }
        }
        $unknown = array_diff(array_keys($data), array_keys($fields));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['data' => __('external_sources.unknown_fields', ['fields' => implode(', ', $unknown)])]);
        }

        $editable = array_filter($fields, fn (array $field): bool => ($field['editable'] ?? false) === true);
        $values = [];
        foreach (array_keys($editable) as $name) {
            if (array_key_exists($name, $data)) {
                $values[$name] = $data[$name];
            } elseif (array_key_exists($name, $current)) {
                $values[$name] = $current[$name];
            }
        }

        // An update checks only what the owner changed: a stored value the source itself let through (say an enum
        // option that was removed later) must not block an edit of another field. The source checks the whole record.
        $checked = $current === [] ? $editable : array_intersect_key($editable, self::changed($values, $current));
        $rules = [];
        $attributes = [];
        foreach ($checked as $name => $field) {
            $rules[$name] = $this->rules($field);
            $attributes[$name] = is_string($field['label'] ?? null) ? $field['label'] : $name;
        }
        // Keys are field names from /meta; dots would be read as nesting, which the name pattern already excludes.
        $validator = Validator::make($values, $rules, [], $attributes);
        if ($validator->fails()) {
            $messages = [];
            foreach ($validator->errors()->messages() as $key => $list) {
                $messages['data.'.$key] = $list;
            }
            throw ValidationException::withMessages($messages);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<mixed>
     */
    private function rules(array $field): array
    {
        $rules = [($field['required'] ?? false) === true ? 'required' : 'nullable'];
        $min = $field['min'] ?? null;
        $max = $field['max'] ?? null;
        $maxLength = is_int($field['maxLength'] ?? null) ? $field['maxLength'] : null;

        $type = FieldType::tryFrom(is_string($field['type'] ?? null) ? $field['type'] : '');
        switch ($type) {
            case FieldType::Text:
                array_push($rules, 'string', 'max:'.($maxLength ?? 10000));
                break;
            case FieldType::Textarea:
                array_push($rules, 'string', 'max:'.($maxLength ?? 100000));
                break;
            case FieldType::Number:
                // Strict: "5" as text is not a number here (the source would get a string).
                array_push($rules, $this->strict(fn (mixed $value): bool => is_int($value) || is_float($value)), 'numeric');
                break;
            case FieldType::Integer:
                array_push($rules, $this->strict(is_int(...)), 'integer');
                break;
            case FieldType::Boolean:
                $rules[] = 'boolean:strict';
                break;
            case FieldType::Datetime:
            case FieldType::Duration:
                array_push($rules, $this->strict(is_int(...)), 'integer', 'min:0');
                break;
            case FieldType::Enum:
                $options = is_array($field['options'] ?? null) ? $field['options'] : [];
                $values = array_map(fn (mixed $option): mixed => is_array($option) ? ($option['value'] ?? null) : null, $options);
                $rules[] = $this->strict(fn (mixed $value): bool => in_array($value, $values, true));
                break;
            case FieldType::Reference:
                array_push($rules, 'string', 'max:200');
                break;
            case FieldType::Json:
                $rules[] = $this->jsonSize();
                break;
            case null:
                // Unknown types are never editable (MetaParser), so this is not reached.
                break;
        }
        // min/max are values for numbers; for text the contract uses maxLength.
        $numeric = in_array($type, [FieldType::Number, FieldType::Integer, FieldType::Datetime, FieldType::Duration], true);
        if ($numeric && (is_int($min) || is_float($min))) {
            $rules[] = 'min:'.$min;
        }
        if ($numeric && (is_int($max) || is_float($max))) {
            $rules[] = 'max:'.$max;
        }

        return $rules;
    }

    private function jsonSize(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (strlen((string) json_encode($value)) > self::MAX_JSON_BYTES) {
                $fail(__('external_sources.json_too_large'));
            }
        };
    }

    /**
     * The body of an update: the editable fields as the mirror has them now, with the owner's changed fields over them.
     * A change keeps only what the owner changed, so a retry after a conflict keeps the other side's newer fields.
     *
     * @param  array<string, mixed>  $changed
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public function updateBody(ExternalCollection $collection, array $changed, array $current): array
    {
        $body = [];
        foreach ($collection->fields() as $field) {
            $name = $field['name'] ?? null;
            if (is_string($name) && ($field['editable'] ?? false) === true && array_key_exists($name, $current)) {
                $body[$name] = $current[$name];
            }
        }

        return array_merge($body, $changed);
    }

    /**
     * The fields of $values that differ from $current: what the owner actually changed.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public static function changed(array $values, array $current): array
    {
        return array_filter($values, fn (mixed $value, string $name): bool => ! array_key_exists($name, $current)
            || self::normalized($current[$name]) !== self::normalized($value), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * A value in a comparable form: whole floats as integers (jsonb gives 5.0 where the form sends 5) and object keys
     * sorted, so a different key order of a json field does not count as a change. An object is wrapped, so {} differs
     * from [].
     */
    private static function normalized(mixed $value): mixed
    {
        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (int) $value;
        }
        $keys = FieldValues::of($value);
        if ($keys !== null) {
            ksort($keys, SORT_STRING);

            return ['object' => array_map(self::normalized(...), $keys)];
        }

        return is_array($value) ? array_map(self::normalized(...), $value) : $value;
    }

    /**
     * A rule that fails unless $test holds for the value as sent (no type juggling).
     *
     * @param  Closure(mixed): bool  $test
     */
    private function strict(Closure $test): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($test): void {
            if ($value !== null && ! $test($value)) {
                $fail(__('validation.in', ['attribute' => $attribute]));
            }
        };
    }
}

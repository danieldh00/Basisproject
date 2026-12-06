<?php

namespace App\Domains\ExternalSource\Client;

use Illuminate\Support\Facades\Validator;

/**
 * Validates and normalizes a /meta answer (contract 1.x, ADR 0018). The source is outside our trust boundary:
 * only known keys are kept, sizes are capped, and anything malformed fails the whole answer (invalid_response).
 * Unknown field types are kept as read-only (`known: false`), so a minor contract bump never breaks the dashboard.
 */
final class MetaParser
{
    /** Major contract versions this dashboard speaks. A new major gets its own client path (/api/admin/v2). */
    public const array SUPPORTED_MAJORS = [1];

    private const string NAME = 'regex:/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

    /**
     * @throws SourceRequestFailed
     */
    public function parse(mixed $body): ContractMeta
    {
        if (! is_array($body)) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: not an object');
        }
        $top = Validator::make($body, [
            'contractVersion' => ['required', 'string', 'regex:/^\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
            'app' => ['required', 'string', 'max:80'],
            'appVersion' => ['nullable', 'string', 'max:40'],
            'collections' => ['required', 'array', 'list', 'max:100'],
        ]);
        $this->guard($top, 'meta');
        /** @var array{contractVersion: string, app: string, appVersion?: string|null, collections: list<mixed>} $valid */
        $valid = $top->validated();

        $major = (int) explode('.', $valid['contractVersion'])[0];
        if (! in_array($major, self::SUPPORTED_MAJORS, true)) {
            throw new SourceRequestFailed(SourceError::UnsupportedContract, $valid['contractVersion']);
        }

        $collections = [];
        $names = [];
        foreach ($valid['collections'] as $collection) {
            $parsed = $this->collection($collection);
            if (in_array($parsed['name'], $names, true)) {
                throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: duplicate collection');
            }
            $names[] = $parsed['name'];
            $collections[] = $parsed;
        }

        return new ContractMeta($valid['contractVersion'], $valid['app'], (string) ($valid['appVersion'] ?? ''), $collections);
    }

    /**
     * @return array{name: string, label: string, writable: bool, creatable: bool, deletable: bool, titleField: string|null, count: int|null, fields: list<array<string, mixed>>}
     */
    private function collection(mixed $collection): array
    {
        if (! is_array($collection)) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: collection not an object');
        }
        $validator = Validator::make($collection, [
            'name' => ['required', 'string', self::NAME],
            'label' => ['required', 'string', 'max:120'],
            'writable' => ['sometimes', 'boolean:strict'],
            'creatable' => ['sometimes', 'boolean:strict'],
            'deletable' => ['sometimes', 'boolean:strict'],
            'titleField' => ['nullable', 'string', 'max:64'],
            'count' => ['nullable', 'integer', 'min:0'],
            'fields' => ['required', 'array', 'list', 'max:200'],
        ]);
        $this->guard($validator, 'collection');
        /** @var array{name: string, label: string, writable?: bool, creatable?: bool, deletable?: bool, titleField?: string|null, count?: int|null, fields: list<mixed>} $valid */
        $valid = $validator->validated();

        $writable = $valid['writable'] ?? false;
        $fields = [];
        $fieldNames = [];
        foreach ($valid['fields'] as $field) {
            $parsed = $this->field($field, $writable);
            if (in_array($parsed['name'], $fieldNames, true)) {
                throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: duplicate field');
            }
            $fieldNames[] = $parsed['name'];
            $fields[] = $parsed;
        }
        $titleField = $valid['titleField'] ?? null;

        return [
            'name' => $valid['name'],
            'label' => $valid['label'],
            'writable' => $writable,
            // Creating and deleting are writes too: a read-only collection allows neither, whatever it claims.
            'creatable' => $writable && ($valid['creatable'] ?? false),
            'deletable' => $writable && ($valid['deletable'] ?? false),
            'titleField' => in_array($titleField, $fieldNames, true) ? $titleField : null,
            'count' => $valid['count'] ?? null,
            'fields' => $fields,
        ];
    }

    /** A rule that accepts only a JSON number (an int, or with $integer false also a float), never a string. */
    private static function strictNumber(bool $integer): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($integer): void {
            if (! is_int($value) && ($integer || ! is_float($value))) {
                $fail($attribute.' is not a number');
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function field(mixed $field, bool $writable): array
    {
        if (! is_array($field)) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: field not an object');
        }
        $validator = Validator::make($field, [
            'name' => ['required', 'string', self::NAME],
            'label' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'max:32'],
            'editable' => ['sometimes', 'boolean:strict'],
            'required' => ['sometimes', 'boolean:strict'],
            // Strict: Laravel's integer/numeric also take numeric strings, which the SPA schema (z.number) refuses.
            'maxLength' => ['sometimes', self::strictNumber(integer: true), 'min:1', 'max:1000000'],
            'min' => ['sometimes', self::strictNumber(integer: false)],
            'max' => ['sometimes', self::strictNumber(integer: false)],
            'options' => ['sometimes', 'array', 'list', 'max:500'],
            'options.*.value' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) && ! is_int($value)) {
                    $fail('option value');
                }
            }],
            'options.*.label' => ['required', 'string', 'max:120'],
            'collection' => ['sometimes', 'string', self::NAME],
            'schemaRef' => ['sometimes', 'string', 'max:200'],
        ]);
        $this->guard($validator, 'field');
        /** @var array{name: string, label: string, type: string, editable?: bool, required?: bool, maxLength?: int, min?: int|float, max?: int|float, options?: list<array{value: string|int, label: string}>, collection?: string, schemaRef?: string} $valid */
        $valid = $validator->validated();

        $type = FieldType::tryFrom($valid['type']);
        if ($type === FieldType::Enum && ! isset($valid['options'])) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'meta: enum without options');
        }
        $known = $type !== null;
        $parsed = [
            'name' => $valid['name'],
            'label' => $valid['label'],
            'type' => $valid['type'],
            'known' => $known,
            // Unknown types are never edited here: we cannot validate what we do not understand.
            'editable' => $writable && $known && ($valid['editable'] ?? false),
            'required' => $valid['required'] ?? false,
        ];
        foreach (['maxLength', 'min', 'max', 'collection', 'schemaRef'] as $key) {
            if (array_key_exists($key, $valid)) {
                $parsed[$key] = $valid[$key];
            }
        }
        if (isset($valid['options'])) {
            $parsed['options'] = array_map(fn (array $option): array => ['value' => $option['value'], 'label' => $option['label']], $valid['options']);
        }

        return $parsed;
    }

    private function guard(\Illuminate\Validation\Validator $validator, string $where): void
    {
        if ($validator->fails()) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, "meta {$where}: ".implode(', ', $validator->errors()->keys()));
        }
    }
}

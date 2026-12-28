<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\FieldValues;
use Illuminate\Foundation\Http\FormRequest;
use stdClass;

/**
 * The field values of a record as the form sent them. Objects and lists (json fields) come from the raw body, because
 * the parsed input turns {} into a list and trims the texts inside.
 */
final class RecordData
{
    /**
     * @return array<string, mixed>
     */
    public static function of(FormRequest $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated('data');
        $raw = FieldValues::of((FieldValues::of(json_decode($request->getContent())) ?? [])['data'] ?? null) ?? [];
        foreach ($data as $name => $value) {
            $sent = $raw[$name] ?? null;
            if ($sent instanceof stdClass || is_array($sent)) {
                $data[$name] = $sent;
            }
        }

        return $data;
    }
}

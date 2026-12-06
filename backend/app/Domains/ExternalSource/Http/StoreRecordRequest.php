<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape only; the fields themselves are checked against /meta by RecordRules.
 */
final class StoreRecordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'data' => ['present', 'array', 'max:200'],
        ];
    }
}

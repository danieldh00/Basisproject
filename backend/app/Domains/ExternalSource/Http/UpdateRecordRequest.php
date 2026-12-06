<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `version` is the version the owner edited; it goes to the source as If-Match.
 */
final class UpdateRecordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'data' => ['present', 'array', 'max:200'],
            'version' => ['required', 'integer', 'min:0'],
        ];
    }
}

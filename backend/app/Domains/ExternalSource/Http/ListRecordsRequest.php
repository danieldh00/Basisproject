<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListRecordsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'deleted' => ['sometimes', Rule::in(['0', '1'])],
            // A field name from /meta (checked in the controller) or the record version.
            'sort' => ['sometimes', 'string', 'max:64', 'regex:/^(_id|_version|[A-Za-z][A-Za-z0-9_-]{0,63})$/'],
            'dir' => ['sometimes', Rule::in(['asc', 'desc'])],
            'filter' => ['sometimes', 'array', 'max:10'],
            'filter.*' => ['string', 'max:200'],
        ];
    }
}

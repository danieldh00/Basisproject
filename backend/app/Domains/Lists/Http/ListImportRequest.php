<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ListImportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'export' => ['required', 'array'],
            'export.meta' => ['required', 'array'],
            'export.meta.soort' => ['required', 'string', 'in:lijstjes-export'],
            'export.ha' => ['required', 'array'],
            'export.data' => ['sometimes', 'array'],
            'replace' => ['sometimes', 'boolean'],
        ];
    }
}

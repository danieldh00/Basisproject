<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

final class DestroyRecordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
        ];
    }
}

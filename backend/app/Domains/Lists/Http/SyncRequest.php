<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class SyncRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mutations' => ['required', 'array', 'min:1', 'max:200'],
            'mutations.*' => ['required', 'array'],
            'mutations.*.id' => ['required', 'uuid'],
            'mutations.*.type' => ['required', 'string', 'max:30'],
        ];
    }
}

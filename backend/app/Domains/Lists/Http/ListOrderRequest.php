<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ListOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}

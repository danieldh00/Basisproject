<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class IngredientsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.name' => ['required', 'string', 'min:1', 'max:100', 'regex:/^[^<>\\x00-\\x1f\\x7f]+$/u'],
            'items.*.quantity' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'items.*.product_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}

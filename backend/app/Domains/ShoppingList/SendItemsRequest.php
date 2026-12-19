<?php

namespace App\Domains\ShoppingList;

use Illuminate\Foundation\Http\FormRequest;

final class SendItemsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'list' => ['required', 'string', 'max:200'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.name' => ['required', 'string', 'min:1', 'max:200'],
            'items.*.quantity' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.unit' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}

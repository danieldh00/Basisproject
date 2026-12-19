<?php

namespace App\Domains\ShoppingList;

use Illuminate\Foundation\Http\FormRequest;

final class SaveConnectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $stored = app(ShoppingListConnection::class)->get() !== null;

        return [
            'url' => ['required', 'string', 'max:300', 'regex:#^https?://[^\s/@]+(:\d{1,5})?(/[^\s]*)?$#i'],
            'token' => [$stored ? 'nullable' : 'required', 'string', 'min:16', 'max:200'],
        ];
    }
}

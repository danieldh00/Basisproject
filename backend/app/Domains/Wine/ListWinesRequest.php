<?php

namespace App\Domains\Wine;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListWinesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['kind' => ['sometimes', Rule::enum(WineKind::class)], 'in_stock' => ['sometimes', 'boolean']];
    }
}

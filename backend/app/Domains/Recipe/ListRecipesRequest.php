<?php

namespace App\Domains\Recipe;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListRecipesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['appliance' => ['sometimes', Rule::enum(Appliance::class)]];
    }
}

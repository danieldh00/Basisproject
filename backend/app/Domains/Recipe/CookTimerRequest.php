<?php

namespace App\Domains\Recipe;

use Illuminate\Foundation\Http\FormRequest;

/** Starts (POST, with `seconds`) or cancels (DELETE) the push for one step timer of the cook view (ADR 0055). */
final class CookTimerRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'recipe_id' => ['required', 'uuid'],
            'position' => ['required', 'integer', 'min:0', 'max:500'],
            'seconds' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'min:1', 'max:86400'],
            'amount' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:100000'],
        ];
    }
}

<?php

namespace App\Domains\Wine;

use Illuminate\Foundation\Http\FormRequest;

final class RateWineRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return WineInput::verdictRules();
    }
}

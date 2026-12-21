<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ListSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'templates_enabled' => ['required', 'boolean'],
            'stores_enabled' => ['required', 'boolean'],
        ];
    }
}

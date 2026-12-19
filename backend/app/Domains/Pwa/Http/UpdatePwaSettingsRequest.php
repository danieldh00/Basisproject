<?php

namespace App\Domains\Pwa\Http;

use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePwaSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $parts = [];
        foreach (PwaPart::values() as $name) {
            $parts["parts.$name"] = ['required'];
        }

        return [
            ...$parts,
            'enabled' => ['required', 'boolean'],
            'parts' => ['required', 'array:'.implode(',', PwaPart::values())],
            'parts.*' => ['required', 'array:enabled,roles'],
            'parts.*.enabled' => ['required', 'boolean'],
            'parts.*.roles' => ['present', 'array', 'max:'.count(PwaSettings::ROLES)],
            'parts.*.roles.*' => ['string', Rule::in(PwaSettings::ROLES)],
        ];
    }
}

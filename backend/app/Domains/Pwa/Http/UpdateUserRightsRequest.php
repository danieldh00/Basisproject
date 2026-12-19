<?php

namespace App\Domains\Pwa\Http;

use App\Domains\Pwa\PwaPart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateUserRightsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $parts = [];
        foreach (PwaPart::values() as $name) {
            $parts["parts.$name"] = ['required', Rule::in(['follow', 'allow', 'deny'])];
        }

        return [
            'parts' => ['required', 'array:'.implode(',', PwaPart::values())],
            ...$parts,
        ];
    }
}

<?php

namespace App\Domains\Access\Http;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateAccessSwitchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }
}

<?php

namespace App\Domains\Status;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['force' => ['sometimes', 'boolean']];
    }
}

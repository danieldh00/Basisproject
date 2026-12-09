<?php

namespace App\Domains\Report\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ChooseOptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['attachment' => ['required', 'uuid']];
    }
}

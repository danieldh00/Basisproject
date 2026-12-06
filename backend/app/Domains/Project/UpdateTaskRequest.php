<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update: only the fields sent are changed.
 */
final class UpdateTaskRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            'done' => ['sometimes', 'boolean:strict'],
            'position' => ['sometimes', 'integer', 'between:0,1000000'],
        ];
    }
}

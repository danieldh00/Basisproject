<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Partial update: only the fields sent are changed. `done` and `status` both exist: `done` for a checkbox,
 * `status` for the board (ADR 0031); sending both is refused, so they can never disagree.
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
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'done' => ['sometimes', 'boolean:strict', 'prohibits:status'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'position' => ['sometimes', 'integer', 'between:0,1000000'],
        ];
    }
}

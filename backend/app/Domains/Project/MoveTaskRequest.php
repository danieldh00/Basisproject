<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Where a task goes: a section of the project (null = without section) and, optionally, before which task.
 */
final class MoveTaskRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'section_id' => ['present', 'nullable', 'uuid'],
            'before_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}

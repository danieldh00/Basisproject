<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreTaskRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            'section_id' => ['sometimes', 'nullable', 'uuid'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            // A new task starts open; ticking it off is a separate change.
            'status' => ['sometimes', Rule::enum(TaskStatus::class)->except([TaskStatus::Done])],
        ];
    }
}

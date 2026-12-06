<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProjectsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            // false (default): the active list; true: only the archive.
            'archived' => ['sometimes', 'boolean'],
        ];
    }
}

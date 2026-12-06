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
            // 0 (default): the active list; 1: only the archive. Only these two, so validation and reading agree.
            'archived' => ['sometimes', Rule::in(['0', '1'])],
        ];
    }
}

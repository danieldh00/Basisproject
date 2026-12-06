<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            'priority' => ['sometimes', Rule::enum(ProjectPriority::class)],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'github_repo' => ['nullable', 'string', 'max:140', 'regex:'.Project::GITHUB_REPO_PATTERN, 'not_regex:/\/\.\.?$/'],
        ];
    }
}

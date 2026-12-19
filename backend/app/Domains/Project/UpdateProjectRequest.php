<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Partial update: only the fields sent are changed.
 */
final class UpdateProjectRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('tags')) {
            $this->merge(['tags' => TagName::normalizeList($this->input('tags'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            'status_auto' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', Rule::enum(ProjectPriority::class)],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'github_repo' => ['sometimes', 'nullable', 'string', 'max:140', 'regex:'.Project::GITHUB_REPO_PATTERN, 'not_regex:/\/\.\.?$/'],
            ...TagName::listRules(),
        ];
    }
}

<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProjectsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('tags')) {
            $this->merge(['tags' => TagName::normalizeList($this->query('tags'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            // 0 (default): the active list; 1: only the archive. Only these two, so validation and reading agree.
            'archived' => ['sometimes', Rule::in(['0', '1'])],
            // Only items that carry ALL of these tags.
            'tags' => ['sometimes', 'array', 'list', 'max:'.TagName::MAX_PER_ITEM],
            'tags.*' => ['required', ...TagName::rules()],
        ];
    }
}

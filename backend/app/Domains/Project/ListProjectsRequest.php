<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagName;
use App\Models\User;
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

    /** The member whose projects to list, or null for the owner (sees all, ADR 0026). */
    public function memberId(): ?string
    {
        $user = $this->user();

        return $user instanceof User && ! $user->isOwner() ? $user->id : null;
    }
}

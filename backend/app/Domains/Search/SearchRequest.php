<?php

namespace App\Domains\Search;

use App\Domains\Tag\TagName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/search: a term (at least 2 characters) and/or tags; optionally which kinds, archive and a limit.
 */
final class SearchRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $term = $this->query('q');
        if (is_string($term)) {
            $term = trim($term);
            // Same as the SPA and the MCP tool: next to tags a too short term is dropped instead of refused.
            if ($this->has('tags') && mb_strlen($term) < 2) {
                $term = null;
            }
            $this->merge(['q' => $term]);
        }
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
            'q' => ['nullable', 'required_without:tags', 'string', 'min:2', 'max:100'],
            'tags' => ['sometimes', 'array', 'list', 'min:1', 'max:'.TagName::MAX_PER_ITEM],
            'tags.*' => ['required', ...TagName::rules()],
            'types' => ['sometimes', 'array', 'list', 'min:1'],
            'types.*' => [Rule::in(GlobalSearch::KINDS)],
            // Here archived=1 means "include the archive"; on /api/projects and /api/ideas it means "only the archive".
            'archived' => ['sometimes', Rule::in(['0', '1'])],
            'limit' => ['sometimes', 'integer', 'between:1,'.GlobalSearch::MAX_LIMIT],
        ];
    }
}

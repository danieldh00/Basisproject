<?php

namespace App\Domains\Idea;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListIdeasRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(IdeaStatus::class)],
            // 0 (default): the active list; 1: only the archive. Only these two, so validation and reading agree.
            'archived' => ['sometimes', Rule::in(['0', '1'])],
        ];
    }
}

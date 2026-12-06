<?php

namespace App\Domains\Idea;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Partial update: only the fields sent are changed.
 */
final class UpdateIdeaRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            // Converted only through POST /api/ideas/{id}/convert.
            'status' => ['sometimes', Rule::enum(IdeaStatus::class)->except(IdeaStatus::Converted)],
        ];
    }
}

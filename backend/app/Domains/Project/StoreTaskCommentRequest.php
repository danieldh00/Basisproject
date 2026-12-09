<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;

/** A reply in the conversation of a task (ADR 0037). */
final class StoreTaskCommentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.TaskComment::MAX_LENGTH],
        ];
    }
}

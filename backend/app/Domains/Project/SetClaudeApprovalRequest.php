<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;

final class SetClaudeApprovalRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }
}

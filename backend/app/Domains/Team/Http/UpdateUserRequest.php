<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'role' => ['sometimes', 'string', Rule::in(UserRole::INVITABLE)],
            'project_ids' => ['sometimes', 'array', 'max:200'],
            'project_ids.*' => ['uuid', 'distinct', Rule::exists('projects', 'id')],
            // Tester (ADR 0076): only counts for a member, within the projects shared with them.
            'tester_project_ids' => ['sometimes', 'array', 'max:200'],
            'tester_project_ids.*' => ['uuid', 'distinct', Rule::exists('projects', 'id')],
        ];
    }
}

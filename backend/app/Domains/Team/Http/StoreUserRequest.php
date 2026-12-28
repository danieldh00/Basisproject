<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // `filter` also wants a dot in the domain: jan@gmail is a typo nobody can sign in with.
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', 'string', Rule::in(UserRole::INVITABLE)],
            'project_ids' => ['present', 'array', 'max:200'],
            'project_ids.*' => ['uuid', 'distinct', Rule::exists('projects', 'id')],
            // Tester (ADR 0076): only counts for a member, within the projects shared with them.
            'tester_project_ids' => ['sometimes', 'array', 'max:200'],
            'tester_project_ids.*' => ['uuid', 'distinct', Rule::exists('projects', 'id')],
        ];
    }
}

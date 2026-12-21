<?php

namespace App\Domains\Lists\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ListMembersRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['present', 'array', 'max:50'],
            'user_ids.*' => ['required', 'uuid', 'distinct', 'exists:users,id'],
        ];
    }
}

<?php

namespace App\Domains\Account;

use Illuminate\Foundation\Http\FormRequest;

final class EndOtherSessionsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // The push subscription of this browser: the only one that stays.
        return ['push_endpoint' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }
}

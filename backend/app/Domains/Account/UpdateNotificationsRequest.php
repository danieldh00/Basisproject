<?php

namespace App\Domains\Account;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateNotificationsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['notify_questions' => ['required', 'boolean']];
    }
}

<?php

namespace App\Domains\Team\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class AcceptInvitationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'token' => ['required', 'string', 'max:200'],
            // Same rule as a password change (UpdateUserPassword).
            'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed'],
        ];
    }
}

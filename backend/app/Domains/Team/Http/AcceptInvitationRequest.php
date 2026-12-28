<?php

namespace App\Domains\Team\Http;

use App\Domains\Auth\NewPassword;
use Illuminate\Foundation\Http\FormRequest;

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
            'password' => [...NewPassword::rules(), 'confirmed'],
        ];
    }
}

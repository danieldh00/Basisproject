<?php

namespace App\Domains\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * Changes the owner's password (PUT /api/auth/user/password). Requires the current password.
 */
final class UpdateUserPassword implements UpdatesUserPasswords
{
    /**
     * @param  User  $user
     * @param  array<string, mixed>  $input
     */
    public function update($user, array $input): void
    {
        /** @var array{password: string} $valid */
        $valid = Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::min(12)->uncompromised(), 'confirmed'],
        ])->validateWithBag('updatePassword');

        $user->forceFill(['password' => $valid['password']])->save();

        // Keep the current session: Sanctum's AuthenticateSession compares this hash on the next /api request.
        // Other sessions keep the old hash and are signed out (ASVS 3.3.3).
        if (request()->hasSession()) {
            request()->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));
        }
    }
}

<?php

namespace App\Domains\Auth;

use App\Domains\Mcp\OAuthGrants;
use App\Domains\Push\PushNotifier;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * Changes the owner's password (PUT /api/auth/user/password). Requires the current password.
 * Sanctum's AuthenticateSession (fortify.middleware) then stores the new hash for this session; other sessions are signed out.
 * MCP connector tokens are revoked too (ADR 0019): connecting Claude again needs the new password. The other devices also
 * stop getting push messages; this browser names its own subscription, so that one stays.
 */
final class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(private readonly OAuthGrants $grants, private readonly PushNotifier $push) {}

    /**
     * @param  User  $user
     * @param  array<string, mixed>  $input
     */
    public function update($user, array $input): void
    {
        /** @var array{password: string, push_endpoint?: string|null} $valid */
        $valid = Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...NewPassword::rules(), 'confirmed'],
            'push_endpoint' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ])->validateWithBag('updatePassword');

        $user->forceFill(['password' => $valid['password']])->save();
        $this->grants->revokeAll($user->id);
        $this->push->forget($user, $valid['push_endpoint'] ?? null);
    }
}

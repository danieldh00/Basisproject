<?php

namespace App\Domains\Team;

use App\Domains\Auth\DummyHash;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

/**
 * Invitation links for members (ADR 0026): a one-time token of the `invites` password broker (stored hashed, valid
 * 48 hours). The link is shown to the owner once; the member opens it, chooses a password and then sets up 2FA.
 * A new link replaces the previous one.
 */
final class Invitations
{
    public function __construct(private readonly AccountActions $accounts) {}

    public function link(User $member): string
    {
        $token = $this->broker()->createToken($member);

        return rtrim(config()->string('app.url'), '/').'/uitnodiging#'.http_build_query([
            'email' => $member->email,
            'token' => $token,
        ]);
    }

    /**
     * Sets the password when e-mail and token match an unexpired invitation; the token is used up.
     *
     * @return User|null the account, or null when the link is unknown, used or expired
     */
    public function accept(string $email, string $token, string $password): ?User
    {
        $broker = $this->broker();
        // Only the columns needed here: the broker's own lookup would load the whole row, 2FA secrets included.
        $user = User::query()->select(['id', 'email', 'role', 'blocked_at'])->where('email', mb_strtolower($email))->first();
        if ($user === null || $user->isOwner() || $user->blocked_at !== null) {
            // Same work as a token check for an unknown address. A member without an open invitation still answers
            // a little faster (no token row to check); the rate limit of 10 per minute keeps that impractical to use.
            Hash::check($token, DummyHash::value());

            return null;
        }

        // One transaction: a new password never goes live while old sessions or AI connections survive. The row lock
        // and the token check under that lock make the link work exactly once, also for two requests at the same moment.
        $accepted = DB::transaction(function () use ($user, $broker, $token, $password): bool {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            if (! $broker->tokenExists($user, $token)) {
                return false;
            }
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            $broker->deleteToken($user);
            // A new password ends every other session and AI connection, as a password change does (ADR 0009/0019):
            // an invitation is also how a forgotten password is reset, so a leaked account must not stay signed in.
            $this->accounts->signOutEverywhere($user);

            return true;
        });

        if (! $accepted) {
            return null;
        }

        return $user;
    }

    private function broker(): PasswordBroker
    {
        $broker = Password::broker('invites');
        assert($broker instanceof PasswordBroker);

        return $broker;
    }
}

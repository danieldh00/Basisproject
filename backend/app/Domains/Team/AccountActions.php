<?php

namespace App\Domains\Team;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\OAuthGrants;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * What the owner can do to a member's account (ADR 0026). Every action ends all sessions and MCP tokens of that
 * account, so a change takes effect at once, and writes the audit log with the owner as actor.
 */
final class AccountActions
{
    public function __construct(
        private readonly OAuthGrants $grants,
        private readonly AuditLog $audit,
    ) {}

    public function block(User $member, User $owner): void
    {
        DB::transaction(function () use ($member, $owner): void {
            $member->forceFill(['blocked_at' => now(), 'remember_token' => null])->save();
            // An open invitation must not work again after unblocking; the owner sends a new link.
            $invites = Password::broker('invites');
            assert($invites instanceof PasswordBroker);
            $invites->deleteToken($member);
            $counts = $this->signOutEverywhere($member);
            $this->audit->record('team.user_blocked', $owner->id, ['member' => $member->id] + $counts);
        });
    }

    public function unblock(User $member, User $owner): void
    {
        DB::transaction(function () use ($member, $owner): void {
            $member->forceFill(['blocked_at' => null])->save();
            $this->audit->record('team.user_unblocked', $owner->id, ['member' => $member->id]);
        });
    }

    /** The member sets up a new authenticator at the next sign-in (lost phone). */
    public function resetTwoFactor(User $member, User $owner): void
    {
        DB::transaction(function () use ($member, $owner): void {
            $member->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
            ])->save();
            $counts = $this->signOutEverywhere($member);
            $this->audit->record('team.two_factor_reset', $owner->id, ['member' => $member->id] + $counts);
        });
    }

    /**
     * @return array{sessions: int, oauth_tokens: int}
     */
    public function signOutEverywhere(User $member): array
    {
        $sessions = DB::table('sessions')->where('user_id', $member->id)->delete();

        return ['sessions' => $sessions, 'oauth_tokens' => $this->grants->revokeAll($member->id)];
    }
}

<?php

namespace App\Domains\Team;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\BuilderTokens\BuilderTokens;
use App\Domains\Mcp\OAuthGrants;
use App\Domains\Project\ProjectMembers;
use App\Domains\Push\PushNotifier;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * What the owner can do to a member's account (ADR 0026, ADR 0034). Every action ends all sessions and MCP tokens of that
 * account, so a change takes effect at once, and writes the audit log with the owner as actor.
 */
final class AccountActions
{
    public function __construct(
        private readonly OAuthGrants $grants,
        private readonly BuilderTokens $builderTokens,
        private readonly ProjectMembers $members,
        private readonly PushNotifier $push,
        private readonly AuditLog $audit,
    ) {}

    public function block(User $member, User $owner): void
    {
        DB::transaction(function () use ($member, $owner): void {
            // A new token instead of none, so a sign-in that waited for its code stays over after unblocking (EndStaleSignIn).
            $member->forceFill(['blocked_at' => now(), 'remember_token' => Str::random(60)])->save();
            // An open invitation must not work again after unblocking; the owner sends a new link.
            $this->dropInvitation($member);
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

    /**
     * Deletes a member or builder (ADR 0034). The row stays so reports, comments and the audit log keep the name; the
     * account is blocked, its e-mail address is freed (anonymised), password and 2FA are wiped, its projects, sessions,
     * connector grants and builder tokens are gone. It can never sign in again and leaves the user list.
     */
    public function delete(User $member, User $owner): void
    {
        DB::transaction(function () use ($member, $owner): void {
            $this->dropInvitation($member);
            $member->forceFill([
                'deleted_at' => now(),
                'blocked_at' => $member->blocked_at ?? now(),
                'email' => 'verwijderd-'.$member->id.'@verwijderd.invalid',
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
            $projects = count($this->members->sync($member->id, [])['removed']);
            $counts = $this->signOutEverywhere($member);
            $this->audit->record('team.user_deleted', $owner->id, ['member' => $member->id, 'projects' => $projects] + $counts);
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
     * Ends sessions, connector grants, builder tokens (ADR 0034) and push subscriptions of the account.
     *
     * @return array{sessions: int, oauth_tokens: int, builder_tokens: int}
     */
    public function signOutEverywhere(User $member): array
    {
        $sessions = DB::table('sessions')->where('user_id', $member->id)->delete();
        $this->push->forget($member);

        return [
            'sessions' => $sessions,
            'oauth_tokens' => $this->grants->revokeAll($member->id),
            'builder_tokens' => $this->builderTokens->revokeAllOf($member->id),
        ];
    }

    private function dropInvitation(User $member): void
    {
        $invites = Password::broker('invites');
        assert($invites instanceof PasswordBroker);
        $invites->deleteToken($member);
    }
}

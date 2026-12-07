<?php

namespace App\Domains\Mcp;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ends connector grants of a user: access and refresh tokens revoked, pending authorization codes removed. All of
 * them (emergency brakes, after a password change and after any 2FA change in the SPA, see McpServiceProvider, so a
 * leaked token dies with the session: ADR 0009, ADR 0019) or those of one client (Instellingen → AI-koppeling,
 * ADR 0025). Revoking lives only here, so both stay in step.
 */
final class OAuthGrants
{
    /** @return int the number of access tokens that were still active */
    public function revokeAll(string $userId): int
    {
        return $this->revoke($userId, null);
    }

    /** @return int the number of access tokens of this client that were still active */
    public function revokeClient(string $userId, string $clientId): int
    {
        return $this->revoke($userId, $clientId);
    }

    private function revoke(string $userId, ?string $clientId): int
    {
        return DB::transaction(function () use ($userId, $clientId): int {
            $tokens = fn (): Builder => DB::table('oauth_access_tokens')->where('user_id', $userId)
                ->when($clientId !== null, fn (Builder $query): Builder => $query->where('client_id', $clientId));
            $tokenIds = $tokens()->where('revoked', false)->pluck('id')->all();
            if ($tokenIds !== []) {
                DB::table('oauth_access_tokens')->whereIn('id', $tokenIds)->update(['revoked' => true, 'updated_at' => now()]);
            }
            // Also refresh tokens of tokens revoked earlier: a refresh token outlives its access token.
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokens()->select('id'))->update(['revoked' => true]);
            DB::table('oauth_auth_codes')->where('user_id', $userId)
                ->when($clientId !== null, fn (Builder $query): Builder => $query->where('client_id', $clientId))
                ->delete();

            return count($tokenIds);
        });
    }
}

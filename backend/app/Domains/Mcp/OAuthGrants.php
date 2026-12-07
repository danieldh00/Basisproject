<?php

namespace App\Domains\Mcp;

use Illuminate\Support\Facades\DB;

/**
 * Ends every connector grant of a user: access and refresh tokens revoked, pending authorization codes removed.
 * Used by the emergency brakes, after a password change and after any 2FA change in the SPA (McpServiceProvider),
 * so a leaked token dies with the session (ADR 0009, ADR 0019).
 */
final class OAuthGrants
{
    /** @return int the number of access tokens that were still active */
    public function revokeAll(string $userId): int
    {
        return DB::transaction(function () use ($userId): int {
            $tokenIds = DB::table('oauth_access_tokens')->where('user_id', $userId)->where('revoked', false)->pluck('id')->all();
            if ($tokenIds !== []) {
                DB::table('oauth_access_tokens')->whereIn('id', $tokenIds)->update(['revoked' => true, 'updated_at' => now()]);
            }
            // Also refresh tokens of tokens revoked earlier: a refresh token outlives its access token.
            DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', DB::table('oauth_access_tokens')->select('id')->where('user_id', $userId))
                ->update(['revoked' => true]);
            DB::table('oauth_auth_codes')->where('user_id', $userId)->delete();

            return count($tokenIds);
        });
    }
}

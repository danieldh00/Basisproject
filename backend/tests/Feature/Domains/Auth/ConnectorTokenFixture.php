<?php

namespace Tests\Feature\Domains\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An active MCP connector grant (access + refresh token) for a user, to check that a security action revokes it
 * (ADR 0019).
 */
trait ConnectorTokenFixture
{
    private function createConnectorToken(string $userId): string
    {
        $clientId = (string) Str::uuid();
        DB::table('oauth_clients')->insert([
            'id' => $clientId, 'name' => 'Claude', 'secret' => null, 'provider' => null,
            'redirect_uris' => '["https://claude.ai/api/mcp/auth_callback"]', 'grant_types' => '["authorization_code","refresh_token"]',
            'revoked' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tokenId = Str::random(80);
        DB::table('oauth_access_tokens')->insert([
            'id' => $tokenId, 'user_id' => $userId, 'client_id' => $clientId, 'name' => null, 'scopes' => '["mcp:use"]',
            'revoked' => false, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addHour(),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => Str::random(80), 'access_token_id' => $tokenId, 'revoked' => false, 'expires_at' => now()->addDays(30),
        ]);

        return $tokenId;
    }

    private function assertConnectorTokenRevoked(string $tokenId): void
    {
        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $tokenId)->value('revoked'));
    }
}

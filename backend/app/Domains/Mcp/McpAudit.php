<?php

namespace App\Domains\Mcp;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\BuilderTokens\BuilderAccessToken;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Passport\AccessToken;

/**
 * Writes one audit entry per MCP write (event `mcp.<action>`), with the signed-in user and the OAuth client or builder token.
 * Context holds ids and codes only, never the text Claude sent.
 */
final class McpAudit
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array<string, scalar|null>  $context
     */
    public function record(Request $request, string $action, array $context): void
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        $clientId = match (true) {
            $token instanceof AccessToken => $token->oauth_client_id,
            $token instanceof BuilderAccessToken => 'builder-token:'.$token->tokenId,
            default => null,
        };

        $this->audit->record('mcp.'.$action, $user instanceof User ? $user->id : null, [
            ...$context,
            'client' => $clientId,
        ]);
    }
}

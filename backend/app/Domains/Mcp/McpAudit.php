<?php

namespace App\Domains\Mcp;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Passport\AccessToken;

/**
 * Writes one audit entry per MCP write (event `mcp.<action>`), with the signed-in owner and the OAuth client.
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
        $clientId = $token instanceof AccessToken ? $token->oauth_client_id : null;

        $this->audit->record('mcp.'.$action, $user instanceof User ? $user->id : null, [
            ...$context,
            'client' => $clientId,
        ]);
    }
}

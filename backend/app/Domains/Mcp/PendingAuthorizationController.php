<?php

namespace App\Domains\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/oauth/pending: the authorization request that waits for the owner's answer, for the consent screen
 * (/koppelen). Returns the client's name and redirect host, the scopes, and the two tokens the approve/deny form
 * needs (Passport's auth_token and the CSRF token). 404 when nothing is pending.
 */
final class PendingAuthorizationController
{
    public function __invoke(Request $request): JsonResponse
    {
        // The session only exists for the SPA (Sanctum stateful requests); anything else has nothing pending.
        $pending = $request->hasSession() ? PendingAuthorization::current($request) : null;
        if ($pending === null) {
            return new JsonResponse(['message' => __('mcp.no_pending'), 'code' => 'no_pending'], 404);
        }

        return new JsonResponse(['data' => [...$pending, 'csrf_token' => $request->session()->token()]]);
    }
}

<?php

namespace App\Domains\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\Client;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;

/**
 * GET /api/oauth/pending: the authorization request Passport parked in the session, for the consent screen
 * (/koppelen). Returns the client's name and redirect host, the scopes, and the two tokens the approve/deny form
 * needs (Passport's auth_token and the CSRF token). 404 when nothing is pending.
 */
final class PendingAuthorizationController
{
    public function __invoke(Request $request, ClientRepository $clients): JsonResponse
    {
        // The session only exists for the SPA (Sanctum stateful requests); anything else has nothing pending.
        if (! $request->hasSession()) {
            return new JsonResponse(['message' => __('mcp.no_pending'), 'code' => 'no_pending'], 404);
        }
        $authToken = $request->session()->get('authToken');
        $serialized = $request->session()->get('authRequest');
        if (! is_string($authToken) || ! is_string($serialized)) {
            return new JsonResponse(['message' => __('mcp.no_pending'), 'code' => 'no_pending'], 404);
        }

        // Same allow-list as Passport's own RetrievesAuthRequestFromSession.
        $authRequest = unserialize($serialized, ['allowed_classes' => [
            AuthorizationRequest::class,
            Client::class,
            Scope::class,
            User::class,
        ]]);
        $client = $authRequest instanceof AuthorizationRequest ? $clients->find($authRequest->getClient()->getIdentifier()) : null;
        if (! $authRequest instanceof AuthorizationRequest || $client === null) {
            return new JsonResponse(['message' => __('mcp.no_pending'), 'code' => 'no_pending'], 404);
        }

        $scopeIds = array_map(fn ($scope): string => $scope->getIdentifier(), $authRequest->getScopes());
        $redirect = $authRequest->getRedirectUri() ?? '';

        return new JsonResponse(['data' => [
            'client_name' => $client->name,
            'redirect_host' => (string) parse_url($redirect, PHP_URL_HOST),
            'scopes' => array_map(fn ($scope): array => ['id' => $scope->id, 'description' => $scope->description], Passport::scopesFor($scopeIds)),
            'auth_token' => $authToken,
            'csrf_token' => $request->session()->token(),
        ]]);
    }
}

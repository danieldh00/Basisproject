<?php

namespace App\Domains\Mcp\BuilderTokens;

use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Contracts\ScopeAuthorizable;

/**
 * The current access token of a request authenticated with a builder token (ADR 0034). Passport's CheckToken and
 * `$user->currentAccessToken()` read this, so /mcp treats it like an OAuth token with only the MCP scope. Code that
 * asks "did this come through the connector?" checks `currentAccessToken() !== null`, which holds for both.
 */
final readonly class BuilderAccessToken implements ScopeAuthorizable
{
    public function __construct(public string $tokenId) {}

    public function can(string $scope): bool
    {
        return $scope === Registrar::OAUTH_SCOPE;
    }

    public function cant(string $scope): bool
    {
        return ! $this->can($scope);
    }
}

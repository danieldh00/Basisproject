<?php

namespace App\Domains\Mcp\BuilderTokens;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on /mcp before `auth:api` (ADR 0034). A bearer token with the builder prefix is looked up here; when it is
 * valid the builder becomes the user of the `api` guard, with a BuilderAccessToken, so `auth:api`, CheckToken and
 * the tools work as with an OAuth token. Any other bearer token passes untouched to Passport. An invalid builder
 * token is refused here (401), so it never reaches Passport's JWT parser.
 */
final class AuthenticateBuilderToken
{
    public function __construct(private readonly BuilderTokens $tokens) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if ($bearer === null || ! str_starts_with($bearer, BuilderTokens::PREFIX)) {
            return $next($request);
        }

        $resolved = $this->tokens->resolve($bearer);
        if ($resolved === null) {
            return new JsonResponse(['message' => __('mcp.builder_token_invalid'), 'code' => 'invalid_token'], 401, [
                'WWW-Authenticate' => 'Bearer error="invalid_token"',
            ]);
        }

        $user = $resolved['user']->withAccessToken(new BuilderAccessToken($resolved['token']->id));
        Auth::guard('api')->setUser($user);

        return $next($request);
    }
}

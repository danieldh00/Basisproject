<?php

namespace App\Domains\Mcp;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Laravel\Passport\Scope;

/**
 * The display data of an authorization request that waits for the owner's answer (ADR 0019). Passport's
 * authorization view hands it over; it is kept in the session as plain data, so the consent screen never has to
 * unserialize Passport's request object. Bound to Passport's auth token: once approve/deny consumes that token,
 * the request no longer counts as pending.
 */
final class PendingAuthorization
{
    public const string SESSION_KEY = 'mcp_pending_authorization';

    /**
     * Authorization view for Passport: remember what to show, then send the browser to the SPA's consent screen.
     *
     * @param  array<string, mixed>  $parameters  Passport's view parameters (client, scopes, request, authToken)
     */
    public static function handOver(array $parameters): RedirectResponse
    {
        $client = $parameters['client'] ?? null;
        $request = $parameters['request'] ?? null;
        $authToken = $parameters['authToken'] ?? null;
        $scopes = is_array($parameters['scopes'] ?? null) ? $parameters['scopes'] : [];

        if ($client instanceof Client && $request instanceof Request && is_string($authToken)) {
            $request->session()->put(self::SESSION_KEY, [
                'client_name' => $client->name,
                'redirect_host' => (string) parse_url($request->string('redirect_uri')->toString(), PHP_URL_HOST),
                'scopes' => array_values(array_map(
                    fn (Scope $scope): array => ['id' => $scope->id, 'description' => $scope->description],
                    array_filter($scopes, fn ($scope): bool => $scope instanceof Scope),
                )),
                'auth_token' => $authToken,
            ]);
        }

        return new RedirectResponse('/koppelen');
    }

    /**
     * The pending request of this session, or null when there is none or Passport already consumed it.
     *
     * @return array{client_name: string, redirect_host: string, scopes: list<array{id: string, description: string}>, auth_token: string}|null
     */
    public static function current(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        $authToken = $request->session()->get('authToken');
        if (! is_array($pending) || ! is_string($authToken) || ($pending['auth_token'] ?? null) !== $authToken) {
            return null;
        }

        /** @var array{client_name: string, redirect_host: string, scopes: list<array{id: string, description: string}>, auth_token: string} $pending */
        return $pending;
    }
}

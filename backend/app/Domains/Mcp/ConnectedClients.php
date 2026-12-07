<?php

namespace App\Domains\Mcp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The OAuth clients (such as the Claude connector) that can still reach /mcp on behalf of a user, and revoking one of
 * them (ADR 0019, shown under Instellingen → AI-koppeling, ADR 0025). A client counts as connected while the user
 * has an access token or a refresh token for it that is neither revoked nor expired.
 */
final class ConnectedClients
{
    /**
     * One row per connected client, most recently renewed first. One query, no N+1. `connected_at` is the first
     * token ever issued to this client for the user (also before an earlier revoke), `last_token_at` the latest one:
     * a token is issued at connecting and at every refresh, not on every call, so it is no "last used".
     *
     * @return list<array{id: string, name: string, redirect_host: string|null, connected_at: string, last_token_at: string}>
     */
    public function list(string $userId): array
    {
        $now = CarbonImmutable::now();
        $rows = DB::table('oauth_clients as c')
            ->join('oauth_access_tokens as t', 't.client_id', '=', 'c.id')
            ->where('t.user_id', $userId)
            ->where('c.revoked', false)
            ->groupBy('c.id', 'c.name', 'c.redirect_uris')
            ->havingRaw('bool_or('.self::ACTIVE_TOKEN.')', [$now, $now])
            ->orderByRaw('max(t.created_at) desc')
            ->select(['c.id', 'c.name', 'c.redirect_uris'])
            ->selectRaw('min(t.created_at) as connected_at, max(t.created_at) as last_token_at')
            ->get();

        $clients = [];
        foreach ($rows as $row) {
            /** @var object{id: string, name: string, redirect_uris: string, connected_at: string, last_token_at: string} $row */
            $clients[] = [
                'id' => $row->id,
                'name' => $row->name,
                'redirect_host' => self::redirectHost($row->redirect_uris),
                'connected_at' => CarbonImmutable::parse($row->connected_at)->utc()->toIso8601ZuluString(),
                'last_token_at' => CarbonImmutable::parse($row->last_token_at)->utc()->toIso8601ZuluString(),
            ];
        }

        return $clients;
    }

    /**
     * Ends every grant of one client for the user: access and refresh tokens revoked, pending codes removed. The
     * client registration itself stays, so connecting again later only needs a new consent.
     *
     * @return string|null the client's name, or null when the user has no working grant for this client
     */
    public function revoke(string $userId, string $clientId): ?string
    {
        return DB::transaction(function () use ($userId, $clientId): ?string {
            $name = DB::table('oauth_clients')->where('id', $clientId)->value('name');
            $now = CarbonImmutable::now();
            $active = DB::table('oauth_access_tokens as t')->where('t.user_id', $userId)->where('t.client_id', $clientId)
                ->whereRaw('('.self::ACTIVE_TOKEN.')', [$now, $now]);
            // Only a grant that still works counts: revoking twice is a 404, not a second audit entry.
            if (! is_string($name) || ! $active->exists()) {
                return null;
            }
            $tokens = DB::table('oauth_access_tokens')->select('id')->where('user_id', $userId)->where('client_id', $clientId);
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokens)->update(['revoked' => true]);
            DB::table('oauth_access_tokens')->where('user_id', $userId)->where('client_id', $clientId)
                ->where('revoked', false)->update(['revoked' => true, 'updated_at' => now()]);
            DB::table('oauth_auth_codes')->where('user_id', $userId)->where('client_id', $clientId)->delete();

            return $name;
        });
    }

    /** Inside the GROUP BY: this token, or its refresh token, still works. Two bindings: now, now. */
    private const string ACTIVE_TOKEN = '(t.revoked = false and (t.expires_at is null or t.expires_at > ?))'
        .' or exists (select 1 from oauth_refresh_tokens r where r.access_token_id = t.id and r.revoked = false'
        .' and (r.expires_at is null or r.expires_at > ?))';

    private static function redirectHost(string $redirectUris): ?string
    {
        $uris = json_decode($redirectUris, true);
        $first = is_array($uris) ? ($uris[0] ?? null) : null;
        $host = is_string($first) ? parse_url($first, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? $host : null;
    }
}

<?php

namespace App\Domains\Mcp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Registration is open to the internet (claude.ai registers itself, RFC 7591). Clients that never got a token
 * within a day are junk or abandoned attempts; this removes them. Clients with tokens stay until revoked.
 */
final class PruneOAuthClientsCommand extends Command
{
    protected $signature = 'mcp:prune-clients';

    protected $description = 'Ruim OAuth-clients op die na een dag nog geen token hebben';

    public function handle(): int
    {
        $deleted = DB::table('oauth_clients')
            ->where('created_at', '<', now()->subDay())
            ->whereNotExists(DB::table('oauth_access_tokens')->select(DB::raw(1))->whereColumn('oauth_access_tokens.client_id', 'oauth_clients.id'))
            ->whereNotExists(DB::table('oauth_auth_codes')->select(DB::raw(1))->whereColumn('oauth_auth_codes.client_id', 'oauth_clients.id'))
            ->delete();

        $this->info("{$deleted} client(s) opgeruimd.");

        return self::SUCCESS;
    }
}

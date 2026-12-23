<?php

namespace App\Domains\Mcp\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Registration is open to the internet (claude.ai registers itself, RFC 7591). Clients that never got a token
 * within a day are junk or abandoned attempts; this removes them. A client that was connected once stays KEEP_DAYS after
 * its last token, also when it was revoked: the other side remembers its registration and only needs a new consent then.
 */
final class PruneOAuthClientsCommand extends Command
{
    private const int KEEP_DAYS = 180;

    protected $signature = 'mcp:prune-clients';

    protected $description = 'Ruim OAuth-clients op die na een dag nog nooit een token hadden, of er al een half jaar geen kregen';

    public function handle(): int
    {
        $deleted = DB::table('oauth_clients')
            ->where('created_at', '<', now()->subDay())
            ->where(static fn (Builder $query) => $query->whereNull('last_token_at')->orWhere('last_token_at', '<', now()->subDays(self::KEEP_DAYS)))
            ->whereNotExists(DB::table('oauth_access_tokens')->select(DB::raw(1))->whereColumn('oauth_access_tokens.client_id', 'oauth_clients.id'))
            ->whereNotExists(DB::table('oauth_auth_codes')->select(DB::raw(1))->whereColumn('oauth_auth_codes.client_id', 'oauth_clients.id'))
            ->delete();

        $this->info("{$deleted} client(s) opgeruimd.");

        return self::SUCCESS;
    }
}

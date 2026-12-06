<?php

namespace App\Domains\Access\Console;

use App\Domains\Access\AccessCertificates;
use App\Domains\Access\AccessConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every minute in the scheduler and once when the scheduler starts (ops/docker/app/entrypoint.sh).
 */
final class RefreshAccessCertificatesCommand extends Command
{
    protected $signature = 'access:refresh-certs';

    protected $description = 'Haal de publieke sleutels van Cloudflare Access op (controle aan de origin)';

    public function handle(AccessCertificates $certificates): int
    {
        $teamDomain = config()->string('access.team_domain');
        $audience = config()->string('access.aud');
        if ($teamDomain === '' && $audience === '') {
            $this->line('Cloudflare Access-controle staat uit (CF_ACCESS_TEAM_DOMAIN en CF_ACCESS_AUD leeg).');

            return self::SUCCESS;
        }
        if (! AccessConfig::valid($teamDomain, $audience)) {
            $this->error('Ongeldige Access-config: vul CF_ACCESS_TEAM_DOMAIN (<team>.cloudflareaccess.com) én CF_ACCESS_AUD in. De app weigert verzoeken tot dit klopt.');

            return self::FAILURE;
        }

        try {
            $count = $certificates->refresh($teamDomain);
        } catch (Throwable $e) {
            // Logged at error level so the health check (servertaak 0006) raises an alarm long before the
            // cached keys expire (24 h) and every request starts failing closed with 503.
            Log::error('Access-sleutels ophalen mislukt', ['exception' => $e::class, 'message' => $e->getMessage()]);
            $this->error('Access-sleutels ophalen mislukt: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$count} Access-sleutel(s) opgeslagen.");

        return self::SUCCESS;
    }
}

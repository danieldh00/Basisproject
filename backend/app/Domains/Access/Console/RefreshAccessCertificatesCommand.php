<?php

namespace App\Domains\Access\Console;

use App\Domains\Access\AccessCertificates;
use App\Domains\Access\AccessConfig;
use Illuminate\Console\Command;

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

        $count = $certificates->refresh($teamDomain);
        $this->info("{$count} Access-sleutel(s) opgeslagen.");

        return self::SUCCESS;
    }
}

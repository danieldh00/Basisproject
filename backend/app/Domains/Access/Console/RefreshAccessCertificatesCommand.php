<?php

namespace App\Domains\Access\Console;

use App\Domains\Access\AccessCertificates;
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
        if ($teamDomain === '') {
            $this->line('Cloudflare Access-controle staat uit (CF_ACCESS_TEAM_DOMAIN leeg).');

            return self::SUCCESS;
        }

        $count = $certificates->refresh($teamDomain);
        $this->info("{$count} Access-sleutel(s) opgeslagen.");

        return self::SUCCESS;
    }
}

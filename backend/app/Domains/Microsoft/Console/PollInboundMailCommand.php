<?php

namespace App\Domains\Microsoft\Console;

use App\Domains\Microsoft\Inbound\InboundMailPoller;
use App\Domains\Microsoft\InboundMail;
use Illuminate\Console\Command;

/**
 * Every minute (scheduler, the container with egress): handles new replies in the shared mailbox (ADR 0045) and forgets
 * the verdicts of mails older than 90 days.
 */
final class PollInboundMailCommand extends Command
{
    protected $signature = 'mail:poll';

    protected $description = 'Verwerk antwoorden per e-mail in het gedeelde postvak als reactie op meldingen';

    public function handle(InboundMailPoller $poller): int
    {
        $handled = $poller->run();
        InboundMail::query()->where('created_at', '<', now()->subDays(90))->delete();
        $this->info("Verwerkt: {$handled}");

        return self::SUCCESS;
    }
}

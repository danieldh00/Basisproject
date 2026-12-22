<?php

namespace App\Domains\House\Console;

use App\Domains\House\HouseCommand;
use App\Domains\House\HouseListener;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Keeps the live value of the house page fresh (ADR 0077). Started by the scheduler container's entrypoint, which
 * restarts it when it ends; it ends every hour so memory never builds up.
 */
final class ListenHouseCommand extends Command
{
    protected $signature = 'house:listen {--rounds=1800 : Rounds before the process ends}';

    protected $description = 'Read the live value of the house page from Home Assistant while someone is watching';

    public function handle(HouseListener $listener): int
    {
        for ($left = (int) $this->option('rounds'); $left > 0; $left--) {
            try {
                $wait = $listener->round();
            } catch (Throwable $e) {
                // For example the database restarting: report it, and let the entrypoint start a fresh process.
                report($e);

                return self::FAILURE;
            }
            // Short naps: a tap on the page should not wait for the next round.
            $naps = $wait * 4;
            do {
                Sleep::for(250)->milliseconds();
            } while (--$naps > 0 && ! HouseCommand::due()->exists());
        }

        return self::SUCCESS;
    }
}

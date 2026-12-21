<?php

namespace App\Domains\Lists\Console;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hourly (routes/console.php, ADR 0073): ticked items leave the list 24 hours after they were ticked, and the stored
 * answers of the write queue are kept for 30 days (longer than any phone stays offline with a queue).
 */
final class PruneListsCommand extends Command
{
    protected $signature = 'lists:prune';

    protected $description = 'Ruim afgevinkte items na 24 uur en oude wachtrij-antwoorden op';

    public function handle(): int
    {
        $items = Cast::int(ListItem::query()->where('status', 'done')->where('completed_at', '<', now()->subDay())->delete());
        $mutations = DB::table('list_mutations')->where('created_at', '<', now()->subDays(30))->delete();
        $this->info("{$items} afgevinkte items en {$mutations} wachtrij-antwoorden opgeruimd.");

        return self::SUCCESS;
    }
}

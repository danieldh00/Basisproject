<?php

namespace App\Domains\Lists\Console;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListImporter;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * `php artisan lists:import export.json` (ADR 0073): loads the export of the Lijstjes add-on (export-lijstjes.js) for the
 * owner. Safe to repeat until the switch-over; a list that exists is skipped unless --replace.
 */
final class ImportListsCommand extends Command
{
    protected $signature = 'lists:import {file : JSON uit export-lijstjes.js} {--replace : bestaande lijsten opnieuw importeren (verliest wijzigingen in het dashboard)}';

    protected $description = 'Importeer de lijstjes uit de export van de Home Assistant-add-on';

    public function handle(ListImporter $importer): int
    {
        $file = (string) $this->argument('file');
        $json = is_file($file) ? file_get_contents($file) : false;
        $export = is_string($json) ? json_decode($json, true) : null;
        $meta = is_array($export) ? ($export['meta'] ?? null) : null;
        if (! is_array($export) || ! is_array($meta) || ($meta['soort'] ?? null) !== 'lijstjes-export') {
            $this->error('Geen geldige export van export-lijstjes.js.');

            return self::FAILURE;
        }
        $owner = User::query()->select(['id', 'role'])->where('role', UserRole::Owner->value)->first();
        if ($owner === null) {
            $this->error('Er is nog geen eigenaar.');

            return self::FAILURE;
        }
        foreach ($importer->import(Cast::map($export), $owner, (bool) $this->option('replace')) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}

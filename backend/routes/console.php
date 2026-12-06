<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Public keys for the Cloudflare Access check at the origin (ADR 0013). Only the scheduler has internet.
Schedule::command('access:refresh-certs')->everyMinute()->withoutOverlapping();

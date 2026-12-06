<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Public keys for the Cloudflare Access check at the origin (ADR 0013). Only the scheduler has internet.
// Short lock: a killed run must not block refreshes for the default 24 h (the keys' cache TTL).
Schedule::command('access:refresh-certs')->everyMinute()->withoutOverlapping(5);

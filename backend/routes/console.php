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

// GitHub issues become tasks (ADR 0017). Pull instead of a webhook: nothing from outside has to reach the app.
Schedule::command('github:sync')->everyFiveMinutes()->withoutOverlapping(10);

// GitHub activity per project: CI, pull requests, commits, live version (ADR 0022).
Schedule::command('github:activity')->everyTenMinutes()->withoutOverlapping(10);

// External sources (ADR 0018): one sync job per enabled source, so a failing source never delays the others.
Schedule::command('external-sources:sync')->everyFiveMinutes()->withoutOverlapping(10);

// Latest available version of the app itself, for Instellingen → Versie (ADR 0044).
Schedule::command('app:check-latest-version')->everyFifteenMinutes()->withoutOverlapping(10);

// MCP connector (ADR 0019): expired and revoked tokens and codes, and registered clients that never connected.
Schedule::command('passport:purge')->dailyAt('03:40')->withoutOverlapping(30);
Schedule::command('mcp:prune-clients')->dailyAt('03:45')->withoutOverlapping(30);

// The project status follows the recent activity (ADR 0056).
Schedule::command('projects:auto-status')->hourly()->withoutOverlapping(30);

// Done tasks leave the board a day after they were done (ADR 0039).
Schedule::command('tasks:archive-done')->hourly()->withoutOverlapping(30);

// Replies by mail in the shared mailbox become reactions on the report (ADR 0045). Only does anything once the Microsoft 365 koppeling is verified.
Schedule::command('mail:poll')->everyMinute()->withoutOverlapping(5);

// A recipe photo that is still waiting gets its download queued again (ADR 0061).
Schedule::command('recipes:fetch-images')->everyFiveMinutes()->withoutOverlapping(10);

// A wine photo that is still waiting gets its download queued again (ADR 0067).
Schedule::command('wines:fetch-images')->everyFiveMinutes()->withoutOverlapping(10);

// Maillog older than 90 days goes (ADR 0049).
Schedule::command('mail:prune-log')->dailyAt('03:50')->withoutOverlapping(30);

// Status monitor (ADR 0071): every 15 minutes each enabled monitor is checked in the queue; history is pruned daily.
Schedule::command('monitors:check')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('monitors:prune')->dailyAt('03:55')->withoutOverlapping(30);

// Ticked list items go after 24 hours, old answers of the offline write queue after 30 days (ADR 0073).
Schedule::command('lists:prune')->hourly()->withoutOverlapping(10);

// Questions and tests that waited for the bundle of a person (ADR 0091). Only hands them to the queue.
Schedule::command('reports:send-notices')->everyMinute()->withoutOverlapping(5);

// Light of the lifelike rooms (ADR 0103): what the container has finished is placed within a minute.
Schedule::command('house:settle-light')->everyMinute()->withoutOverlapping(5);

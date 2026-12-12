<?php

use App\Domains\Mail\MailLogController;
use Illuminate\Support\Facades\Route;

// Instellingen → Maillog (ADR 0049). Owner-only: RestrictMembers does not list this route name for members.
Route::get('/mail-log', MailLogController::class)
    ->middleware(['auth:sanctum', 'throttle:60,1,mail-log'])
    ->name('mail-log');

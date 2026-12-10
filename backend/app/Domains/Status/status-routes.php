<?php

use App\Domains\Status\StatusController;
use App\Domains\Status\VersionController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');

// Instellingen → Versie (ADR 0044). Owner-only: RestrictMembers does not list this route name for members.
Route::get('/app/version', VersionController::class)
    ->middleware(['auth:sanctum', 'throttle:60,1,app-version'])
    ->name('app.version');

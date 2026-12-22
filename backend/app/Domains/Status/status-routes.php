<?php

use App\Domains\Status\StatusController;
use App\Domains\Status\UpdateController;
use App\Domains\Status\VersionController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');

// Instellingen → Versie (ADR 0044). Owner-only: RestrictMembers does not list this route name for members.
Route::get('/app/version', VersionController::class)
    ->middleware(['auth:sanctum', 'throttle:60,1,app-version'])
    ->name('app.version');

// "Controleer nu" (ADR 0050): queues a fresh check, the page polls GET /app/version for the new answer.
Route::post('/app/version/check', [VersionController::class, 'check'])
    ->middleware(['auth:sanctum', 'throttle:6,1,app-version-check'])
    ->name('app.version.check');

// "Nu updaten" (ADR 0046). Owner-only; starting needs a recent password confirmation. The limit only stops hammering; a second
// request while one is waiting or running is already refused (SelfUpdate::busy).
Route::get('/app/update', [UpdateController::class, 'show'])
    ->middleware(['auth:sanctum', 'throttle:120,1,app-update-read'])
    ->name('app.update.show');
Route::post('/app/update', [UpdateController::class, 'store'])
    ->middleware(['auth:sanctum', 'password.confirm', 'throttle:6,1,app-update-start'])
    ->name('app.update.store');

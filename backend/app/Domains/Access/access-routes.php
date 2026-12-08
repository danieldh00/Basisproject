<?php

use App\Domains\Access\Http\AccessSwitchController;
use Illuminate\Support\Facades\Route;

// Cloudflare Access switch (ADR 0027). Owner-only: RestrictMembers does not list these route names.
Route::middleware(['auth:sanctum'])->prefix('access')->name('access.')->group(function (): void {
    Route::get('/', [AccessSwitchController::class, 'show'])->middleware('throttle:60,1,access-read')->name('show');
    Route::put('/', [AccessSwitchController::class, 'update'])->middleware(['password.confirm', 'throttle:10,1,access-write'])->name('update');
});

<?php

use App\Domains\Pwa\Http\PwaController;
use App\Domains\Pwa\Http\PwaInviteController;
use App\Domains\Pwa\Http\PwaUserRightsController;
use Illuminate\Support\Facades\Route;

// Mobile app (ADR 0053). `config` is also for members (RestrictMembers::ALLOWED); `settings` is owner only.
Route::middleware(['auth:sanctum'])->prefix('pwa')->name('pwa.')->group(function (): void {
    Route::get('/config', [PwaController::class, 'config'])->middleware('throttle:120,1,pwa-read')->name('config');
    Route::get('/settings', [PwaController::class, 'show'])->middleware('throttle:60,1,pwa-read')->name('settings.show');
    Route::put('/settings', [PwaController::class, 'update'])->middleware(['password.confirm', 'throttle:10,1,pwa-write'])->name('settings.update');
    Route::post('/users/{user}/invite', PwaInviteController::class)->whereUuid('user')->middleware('throttle:20,1,pwa-invite')->name('invite');
    Route::get('/users/{user}/rights', [PwaUserRightsController::class, 'show'])->whereUuid('user')->middleware('throttle:60,1,pwa-read')->name('rights.show');
    Route::put('/users/{user}/rights', [PwaUserRightsController::class, 'update'])->whereUuid('user')->middleware(['password.confirm', 'throttle:20,1,pwa-write'])->name('rights.update');
});

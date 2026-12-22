<?php

use App\Domains\Push\Http\PushController;
use Illuminate\Support\Facades\Route;

// Push subscriptions of the mobile app (ADR 0053). Members may use them too (RestrictMembers::ALLOWED).
Route::middleware(['auth:sanctum'])->prefix('pwa/push')->name('pwa.push.')->group(function (): void {
    Route::get('/', [PushController::class, 'show'])->middleware('throttle:60,1,pwa-push-read')->name('show');
    Route::middleware('throttle:20,1,pwa-push-write')->group(function (): void {
        Route::post('/subscriptions', [PushController::class, 'store'])->name('store');
        Route::delete('/subscriptions', [PushController::class, 'destroy'])->name('destroy');
        Route::put('/topics', [PushController::class, 'updateTopic'])->name('topics');
    });
});

<?php

use App\Domains\Microsoft\Http\MicrosoftController;
use Illuminate\Support\Facades\Route;

// Microsoft 365 koppeling (ADR 0045): shared mailbox for outgoing mail and replies by mail. Owner only (RestrictMembers).
Route::middleware(['auth:sanctum'])->prefix('microsoft')->name('microsoft.')->group(function (): void {
    Route::get('/', [MicrosoftController::class, 'show'])->middleware('throttle:120,1')->name('show');

    Route::middleware('throttle:10,1,microsoft')->group(function (): void {
        Route::post('/verify', [MicrosoftController::class, 'verify'])->name('verify');

        // Making the app, the mailbox and the scope, and removing the koppeling: only after a recent password confirmation.
        Route::middleware('password.confirm')->group(function (): void {
            Route::post('/connect', [MicrosoftController::class, 'connect'])->name('connect');
            Route::post('/mailbox', [MicrosoftController::class, 'mailbox'])->name('mailbox');
            Route::delete('/', [MicrosoftController::class, 'destroy'])->name('destroy');
        });
    });
});

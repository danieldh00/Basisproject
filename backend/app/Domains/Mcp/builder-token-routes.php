<?php

use App\Domains\Mcp\BuilderTokens\Http\BuilderTokenController;
use Illuminate\Support\Facades\Route;

// Instellingen → Koppelingen → Bouwtokens (ADR 0034): long-lived /mcp tokens for builder accounts. Owner only.
Route::middleware(['auth:sanctum'])->prefix('builder-tokens')->name('builder-tokens.')->group(function (): void {
    Route::get('/', [BuilderTokenController::class, 'index'])->middleware('throttle:120,1,builder-tokens-read')->name('index');
    Route::middleware(['password.confirm', 'throttle:10,1,builder-tokens'])->group(function (): void {
        Route::post('/', [BuilderTokenController::class, 'store'])->name('store');
        Route::delete('/{token}', [BuilderTokenController::class, 'destroy'])->whereUuid('token')->name('destroy');
    });
});

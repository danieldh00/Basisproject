<?php

use App\Domains\Mcp\PendingAuthorizationController;
use Illuminate\Support\Facades\Route;

// The consent screen of the MCP connector reads the pending OAuth request from the session (ADR 0019).
Route::middleware(['auth:sanctum', 'throttle:30,1,oauth-pending'])->group(function (): void {
    Route::get('oauth/pending', PendingAuthorizationController::class)->name('oauth.pending');
});

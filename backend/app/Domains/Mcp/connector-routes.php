<?php

use App\Domains\Mcp\ConnectedClientsController;
use Illuminate\Support\Facades\Route;

// Instellingen → AI-koppeling (ADR 0019, ADR 0025): which AI apps reach /mcp on the owner's behalf, and revoking one.
Route::middleware(['auth:sanctum'])->prefix('mcp/clients')->name('mcp-clients.')->group(function (): void {
    Route::get('/', [ConnectedClientsController::class, 'index'])->middleware('throttle:120,1,mcp-clients-read')->name('index');
    Route::delete('/{client}', [ConnectedClientsController::class, 'destroy'])
        ->whereUuid('client')
        ->middleware(['throttle:10,1,mcp-clients', 'password.confirm'])
        ->name('destroy');
});

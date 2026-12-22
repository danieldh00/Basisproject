<?php

use App\Domains\House\Http\HouseConnectionController;
use App\Domains\House\Http\HouseFrameController;
use App\Domains\House\Http\HouseLiveController;
use Illuminate\Support\Facades\Route;

// Live house page (ADR 0077). Owner only: these names are not in the allow-lists of RestrictMembers.
Route::middleware(['auth:sanctum'])->prefix('house')->name('house.')->group(function (): void {
    Route::get('/live', HouseLiveController::class)->middleware('throttle:300,1,house-live')->name('live');
    Route::get('/connection', [HouseConnectionController::class, 'show'])->middleware('throttle:120,1,house-read')->name('connection.show');

    Route::middleware(['password.confirm', 'throttle:10,1,house-write'])->group(function (): void {
        Route::put('/connection', [HouseConnectionController::class, 'store'])->name('connection.store');
        Route::delete('/connection', [HouseConnectionController::class, 'destroy'])->name('connection.destroy');
    });
});

// Public on purpose: Caddy asks this before it serves the /huis page, also to a visitor who still has to sign in.
Route::get('/house/frame', HouseFrameController::class)->middleware('throttle:300,1,house-frame')->name('house.frame');

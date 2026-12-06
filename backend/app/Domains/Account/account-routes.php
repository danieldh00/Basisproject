<?php

use App\Domains\Account\MeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::get('/me', MeController::class)->name('account.me');
});

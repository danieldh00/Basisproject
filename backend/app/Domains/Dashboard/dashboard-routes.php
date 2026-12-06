<?php

use App\Domains\Dashboard\ShowDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', ShowDashboardController::class)
    ->middleware(['auth:sanctum', 'throttle:120,1,dashboard-read'])
    ->name('dashboard.show');

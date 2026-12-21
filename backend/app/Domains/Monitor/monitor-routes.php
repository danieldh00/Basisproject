<?php

use App\Domains\Monitor\Http\CheckNowController;
use App\Domains\Monitor\Http\DestroyCredentialsController;
use App\Domains\Monitor\Http\DestroyMonitorController;
use App\Domains\Monitor\Http\ListMonitorsController;
use App\Domains\Monitor\Http\ShowMonitorController;
use App\Domains\Monitor\Http\StoreCredentialsController;
use App\Domains\Monitor\Http\StoreMonitorController;
use App\Domains\Monitor\Http\UpdateMonitorController;
use Illuminate\Support\Facades\Route;

// Status monitor (ADR 0071). `monitors.index` is also for members (RestrictMembers::ALLOWED, own projects only); the rest is owner only.
Route::middleware(['auth:sanctum'])->prefix('monitors')->name('monitors.')->group(function (): void {
    Route::get('/', ListMonitorsController::class)->middleware('throttle:120,1,monitors-read')->name('index');
    Route::get('/{monitor}', ShowMonitorController::class)->whereUuid('monitor')->middleware('throttle:120,1,monitors-read')->name('show');

    Route::middleware('throttle:60,1,monitors-write')->group(function (): void {
        Route::post('/', StoreMonitorController::class)->name('store');
        Route::patch('/{monitor}', UpdateMonitorController::class)->whereUuid('monitor')->name('update');
        Route::delete('/{monitor}', DestroyMonitorController::class)->whereUuid('monitor')->name('destroy');
    });

    // The token of a health API: only after a recent password confirmation, like the tokens of external sources.
    Route::middleware(['password.confirm', 'throttle:10,1,monitors-credentials'])->group(function (): void {
        Route::put('/{monitor}/credentials', StoreCredentialsController::class)->whereUuid('monitor')->name('credentials.store');
        Route::delete('/{monitor}/credentials', DestroyCredentialsController::class)->whereUuid('monitor')->name('credentials.destroy');
    });

    Route::post('/{monitor}/check', CheckNowController::class)->whereUuid('monitor')->middleware('throttle:12,1,monitors-check')->name('check');
});

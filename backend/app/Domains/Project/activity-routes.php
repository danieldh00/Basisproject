<?php

use App\Domains\Project\ListProjectActivityController;
use App\Domains\Project\ShowProjectActivityController;
use Illuminate\Support\Facades\Route;

// GitHub activity per project (ADR 0022). Read-only: the queue fetches, these routes only read the stored rows.
Route::middleware(['auth:sanctum', 'throttle:120,1,projects-activity'])->prefix('projects')->name('projects.activity.')->group(function (): void {
    Route::get('/activity', ListProjectActivityController::class)->name('index');
    Route::get('/{project}/activity', ShowProjectActivityController::class)->whereUuid('project')->name('show');
});

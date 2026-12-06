<?php

use App\Domains\Project\ArchiveProjectController;
use App\Domains\Project\ListProjectsController;
use App\Domains\Project\ShowProjectController;
use App\Domains\Project\StoreProjectController;
use App\Domains\Project\UpdateProjectController;
use Illuminate\Support\Facades\Route;

// Route parameters are UUIDs; anything else is a 404 before it reaches PostgreSQL.
Route::middleware(['auth:sanctum'])->prefix('projects')->name('projects.')->group(function (): void {
    Route::middleware('throttle:120,1')->group(function (): void {
        Route::get('/', ListProjectsController::class)->name('index');
        Route::get('/{project}', ShowProjectController::class)->whereUuid('project')->name('show');
    });
    Route::middleware('throttle:60,1')->group(function (): void {
        Route::post('/', StoreProjectController::class)->name('store');
        Route::patch('/{project}', UpdateProjectController::class)->whereUuid('project')->name('update');
        Route::post('/{project}/archive', ArchiveProjectController::class)->whereUuid('project')->name('archive');
        Route::delete('/{project}/archive', ArchiveProjectController::class)->whereUuid('project')->name('restore');
    });
});

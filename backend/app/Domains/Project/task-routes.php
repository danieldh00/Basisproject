<?php

use App\Domains\Project\DestroyTaskController;
use App\Domains\Project\ListTasksController;
use App\Domains\Project\StoreTaskController;
use App\Domains\Project\UpdateTaskController;
use Illuminate\Support\Facades\Route;

// Tasks live under their project. Both ids are UUIDs; anything else is a 404 before it reaches PostgreSQL.
Route::middleware(['auth:sanctum'])->prefix('projects/{project}/tasks')->name('tasks.')->group(function (): void {
    Route::middleware('throttle:120,1,tasks-read')->group(function (): void {
        Route::get('/', ListTasksController::class)->whereUuid('project')->name('index');
    });
    // Ticking off tasks is fast work, so writes get a roomier limit than projects.
    Route::middleware('throttle:120,1,tasks-write')->group(function (): void {
        Route::post('/', StoreTaskController::class)->whereUuid('project')->name('store');
        Route::patch('/{task}', UpdateTaskController::class)->whereUuid(['project', 'task'])->name('update');
        Route::delete('/{task}', DestroyTaskController::class)->whereUuid(['project', 'task'])->name('destroy');
    });
});

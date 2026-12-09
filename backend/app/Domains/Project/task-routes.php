<?php

use App\Domains\Project\DestroyTaskController;
use App\Domains\Project\ListTasksController;
use App\Domains\Project\MoveTaskController;
use App\Domains\Project\StoreTaskController;
use App\Domains\Project\TaskArchiveController;
use App\Domains\Project\TaskCommentController;
use App\Domains\Project\TaskSectionController;
use App\Domains\Project\UpdateTaskController;
use Illuminate\Support\Facades\Route;

// Tasks live under their project. Both ids are UUIDs; anything else is a 404 before it reaches PostgreSQL.
Route::middleware(['auth:sanctum'])->prefix('projects/{project}/tasks')->name('tasks.')->group(function (): void {
    Route::middleware('throttle:120,1,tasks-read')->group(function (): void {
        Route::get('/', ListTasksController::class)->whereUuid('project')->name('index');
        // The conversation of a task (ADR 0037); owner only, as every route not in RestrictMembers::ALLOWED.
        // The archive (ADR 0039): done tasks that left the board.
        Route::get('/archive', [TaskArchiveController::class, 'index'])->whereUuid('project')->name('archive.index');
        Route::get('/{task}/comments', [TaskCommentController::class, 'index'])->whereUuid(['project', 'task'])->name('comments.index');
    });
    // Ticking off tasks is fast work, so writes get a roomier limit than projects.
    Route::middleware('throttle:120,1,tasks-write')->group(function (): void {
        Route::post('/', StoreTaskController::class)->whereUuid('project')->name('store');
        Route::patch('/{task}', UpdateTaskController::class)->whereUuid(['project', 'task'])->name('update');
        Route::delete('/{task}', DestroyTaskController::class)->whereUuid(['project', 'task'])->name('destroy');
        Route::post('/{task}/move', MoveTaskController::class)->whereUuid(['project', 'task'])->name('move');
        Route::post('/{task}/comments', [TaskCommentController::class, 'store'])->whereUuid(['project', 'task'])->name('comments.store');
        Route::post('/archive-done', [TaskArchiveController::class, 'archiveDone'])->whereUuid('project')->name('archive.done');
        Route::post('/{task}/archive', [TaskArchiveController::class, 'store'])->whereUuid(['project', 'task'])->name('archive.store');
        Route::delete('/{task}/archive', [TaskArchiveController::class, 'destroy'])->whereUuid(['project', 'task'])->name('archive.destroy');
        Route::post('/sections-from-prefixes', [TaskSectionController::class, 'fromPrefixes'])->whereUuid('project')->name('sections-from-prefixes');
    });
});

// Sections of the task list (ADR 0031); same limits as the tasks themselves.
Route::middleware(['auth:sanctum', 'throttle:120,1,tasks-write'])->prefix('projects/{project}/task-sections')->name('task-sections.')->group(function (): void {
    Route::post('/', [TaskSectionController::class, 'store'])->whereUuid('project')->name('store');
    Route::patch('/{section}', [TaskSectionController::class, 'update'])->whereUuid(['project', 'section'])->name('update');
    Route::delete('/{section}', [TaskSectionController::class, 'destroy'])->whereUuid(['project', 'section'])->name('destroy');
});

<?php

use App\Domains\Project\ArchiveProjectController;
use App\Domains\Project\ListProjectsController;
use App\Domains\Project\ListProjectSummariesController;
use App\Domains\Project\RestoreProjectController;
use App\Domains\Project\SetClaudeApprovalController;
use App\Domains\Project\ShowProjectController;
use App\Domains\Project\StoreProjectController;
use App\Domains\Project\UpdateProjectController;
use Illuminate\Support\Facades\Route;

// Route parameters are UUIDs; anything else is a 404 before it reaches PostgreSQL.
Route::middleware(['auth:sanctum'])->prefix('projects')->name('projects.')->group(function (): void {
    // Each group gets its own counter (third parameter); without a prefix all groups share one per user.
    Route::middleware('throttle:120,1,projects-read')->group(function (): void {
        Route::get('/', ListProjectsController::class)->name('index');
        Route::get('/summaries', ListProjectSummariesController::class)->name('summaries');
        Route::get('/{project}', ShowProjectController::class)->whereUuid('project')->name('show');
    });
    Route::middleware('throttle:60,1,projects-write')->group(function (): void {
        Route::post('/', StoreProjectController::class)->name('store');
        Route::patch('/{project}', UpdateProjectController::class)->whereUuid('project')->name('update');
        Route::post('/{project}/archive', ArchiveProjectController::class)->whereUuid('project')->name('archive');
        Route::delete('/{project}/archive', RestoreProjectController::class)->whereUuid('project')->name('restore');
    });
    // "Claude mag goedkeuren via MCP" (ADR 0094): owner only (RestrictMembers), after a recent password confirmation.
    Route::put('/{project}/claude-approval', SetClaudeApprovalController::class)->whereUuid('project')
        ->middleware(['password.confirm', 'throttle:20,1,projects-claude-approval'])->name('claude-approval');
});

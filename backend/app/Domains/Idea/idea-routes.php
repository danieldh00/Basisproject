<?php

use App\Domains\Idea\ArchiveIdeaController;
use App\Domains\Idea\ConvertIdeaController;
use App\Domains\Idea\ListIdeasController;
use App\Domains\Idea\RestoreIdeaController;
use App\Domains\Idea\ShowIdeaController;
use App\Domains\Idea\StoreIdeaController;
use App\Domains\Idea\UpdateIdeaController;
use Illuminate\Support\Facades\Route;

// Route parameters are UUIDs; anything else is a 404 before it reaches PostgreSQL.
Route::middleware(['auth:sanctum'])->prefix('ideas')->name('ideas.')->group(function (): void {
    // Each group gets its own counter (third parameter); without a prefix all groups share one per user.
    Route::middleware('throttle:120,1,ideas-read')->group(function (): void {
        Route::get('/', ListIdeasController::class)->name('index');
        Route::get('/{idea}', ShowIdeaController::class)->whereUuid('idea')->name('show');
    });
    Route::middleware('throttle:60,1,ideas-write')->group(function (): void {
        Route::post('/', StoreIdeaController::class)->name('store');
        Route::patch('/{idea}', UpdateIdeaController::class)->whereUuid('idea')->name('update');
        Route::post('/{idea}/archive', ArchiveIdeaController::class)->whereUuid('idea')->name('archive');
        Route::delete('/{idea}/archive', RestoreIdeaController::class)->whereUuid('idea')->name('restore');
        Route::post('/{idea}/convert', ConvertIdeaController::class)->whereUuid('idea')->name('convert');
    });
});

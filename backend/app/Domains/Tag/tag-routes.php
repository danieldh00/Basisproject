<?php

use App\Domains\Tag\DestroyTagController;
use App\Domains\Tag\ListTagsController;
use App\Domains\Tag\UpdateTagController;
use Illuminate\Support\Facades\Route;

// Tags are made by giving a project or idea a new name (their `tags` field); here they are listed and managed.
Route::middleware(['auth:sanctum'])->prefix('tags')->name('tags.')->group(function (): void {
    Route::get('/', ListTagsController::class)->middleware('throttle:120,1,tags-read')->name('index');
    Route::middleware('throttle:60,1,tags-write')->group(function (): void {
        Route::patch('/{tag}', UpdateTagController::class)->whereUuid('tag')->name('update');
        Route::delete('/{tag}', DestroyTagController::class)->whereUuid('tag')->name('destroy');
    });
});

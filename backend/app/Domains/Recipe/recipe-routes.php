<?php

use App\Domains\Recipe\ArchiveRecipeController;
use App\Domains\Recipe\ListRecipesController;
use App\Domains\Recipe\ShowRecipeController;
use Illuminate\Support\Facades\Route;

// Recipe tracker (ADR 0054). Owner only: members are not in RestrictMembers::ALLOWED. Recipes are written over MCP.
Route::middleware(['auth:sanctum'])->prefix('recipes')->name('recipes.')->group(function (): void {
    Route::middleware('throttle:120,1,recipes-read')->group(function (): void {
        Route::get('/', ListRecipesController::class)->name('index');
        Route::get('/{recipe}', ShowRecipeController::class)->whereUuid('recipe')->name('show');
    });
    Route::post('/{recipe}/archive', ArchiveRecipeController::class)->whereUuid('recipe')->middleware('throttle:60,1,recipes-write')->name('archive');
});

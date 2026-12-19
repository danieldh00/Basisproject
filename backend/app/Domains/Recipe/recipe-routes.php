<?php

use App\Domains\Recipe\ArchiveRecipeController;
use App\Domains\Recipe\CookTimerController;
use App\Domains\Recipe\ListRecipesController;
use App\Domains\Recipe\RecipeImageController;
use App\Domains\Recipe\ShowRecipeController;
use Illuminate\Support\Facades\Route;

// Recipe tracker (ADR 0054). Owner only: members are not in RestrictMembers::ALLOWED. Recipes are written over MCP.
Route::middleware(['auth:sanctum'])->prefix('recipes')->name('recipes.')->group(function (): void {
    // Push when a cook-view timer ends (ADR 0055). Before `/{recipe}` so `timers` is never read as an id.
    Route::middleware('throttle:60,1,recipes-write')->prefix('timers')->name('timers.')->group(function (): void {
        Route::post('/', [CookTimerController::class, 'store'])->name('store');
        Route::delete('/', [CookTimerController::class, 'destroy'])->name('destroy');
    });
    Route::middleware('throttle:120,1,recipes-read')->group(function (): void {
        Route::get('/', ListRecipesController::class)->name('index');
        Route::get('/{recipe}', ShowRecipeController::class)->whereUuid('recipe')->name('show');
        Route::get('/{recipe}/image', RecipeImageController::class)->whereUuid('recipe')->name('image');
    });
    Route::post('/{recipe}/archive', ArchiveRecipeController::class)->whereUuid('recipe')->middleware('throttle:60,1,recipes-write')->name('archive');
});

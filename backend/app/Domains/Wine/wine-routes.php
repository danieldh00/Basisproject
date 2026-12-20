<?php

use App\Domains\Wine\ListWinesController;
use App\Domains\Wine\OpenBottleController;
use App\Domains\Wine\QuizController;
use App\Domains\Wine\RateWineController;
use App\Domains\Wine\RecipesForWineController;
use App\Domains\Wine\ShowWineController;
use App\Domains\Wine\StoreWineController;
use App\Domains\Wine\TasteProfileController;
use App\Domains\Wine\UploadWinePhotoController;
use App\Domains\Wine\WineImageController;
use App\Domains\Wine\WinesForRecipeController;
use Illuminate\Support\Facades\Route;

// Wine cellar (ADR 0066). Owner only: not in RestrictMembers::ALLOWED. Wines are written over MCP; the app reads them,
// opens a bottle and saves the owner's verdict.
Route::middleware(['auth:sanctum'])->group(function (): void {
    Route::middleware('throttle:120,1,wines-read')->group(function (): void {
        Route::get('/wines', ListWinesController::class)->name('wines.index');
        Route::get('/wines/quiz', [QuizController::class, 'show'])->name('wines.quiz');
        Route::get('/wines/taste', TasteProfileController::class)->name('wines.taste');
        Route::get('/wines/{wine}', ShowWineController::class)->whereUuid('wine')->name('wines.show');
        Route::get('/wines/{wine}/image', WineImageController::class)->whereUuid('wine')->name('wines.image');
        Route::get('/wines/{wine}/recipes', RecipesForWineController::class)->whereUuid('wine')->name('wines.recipes');
        Route::get('/recipes/{recipe}/wines', WinesForRecipeController::class)->whereUuid('recipe')->name('wines.for-recipe');
    });
    Route::middleware('throttle:60,1,wines-write')->group(function (): void {
        Route::post('/wines', StoreWineController::class)->middleware('throttle:30,1,wines-add')->name('wines.store');
        Route::post('/wines/{wine}/photo', UploadWinePhotoController::class)->whereUuid('wine')->middleware('throttle:30,1,wines-add')->name('wines.photo');
        Route::put('/wines/quiz', [QuizController::class, 'save'])->name('wines.quiz.save');
        Route::post('/wines/{wine}/verdict', RateWineController::class)->whereUuid('wine')->name('wines.verdict');
        Route::post('/wines/{wine}/open', OpenBottleController::class)->whereUuid('wine')->name('wines.open');
    });
});

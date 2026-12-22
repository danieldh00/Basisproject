<?php

use App\Domains\Lists\Http\AddIngredientsController;
use App\Domains\Lists\Http\ListImportController;
use App\Domains\Lists\Http\ListsController;
use App\Domains\Lists\Http\ListStoresController;
use App\Domains\Lists\Http\ListSyncController;
use Illuminate\Support\Facades\Route;

// Lists (Lijstjes, ADR 0073). Members and recipes accounts get the route names in RestrictMembers; the mobile app part `lists`
// (X-Pwa-Part) switches the whole module on or off. Rights per list are checked in ListAccess: a list that is not yours is a 404.
Route::middleware(['auth:sanctum'])->prefix('lists')->name('lists.')->group(function (): void {
    Route::get('/content', [ListsController::class, 'content'])->middleware('throttle:120,1,lists-read')->name('content');
    Route::get('/people', [ListsController::class, 'people'])->middleware('throttle:60,1,lists-read')->name('people');
    Route::middleware('throttle:120,1,lists-write')->group(function (): void {
        Route::post('/import', ListImportController::class)->middleware('throttle:10,1,lists-import')->name('import');
        Route::post('/sync', ListSyncController::class)->name('sync');
        Route::put('/order', [ListsController::class, 'order'])->name('order');
        Route::put('/sharing', [ListsController::class, 'sharing'])->name('sharing');
        Route::put('/{list}/settings', [ListsController::class, 'settings'])->whereUuid('list')->name('settings');
        Route::put('/{list}/members', [ListsController::class, 'members'])->whereUuid('list')->name('members');
        Route::post('/{list}/stores', [ListStoresController::class, 'storeShop'])->whereUuid('list')->name('stores.store');
        Route::delete('/{list}/stores/{store}', [ListStoresController::class, 'destroyShop'])->whereUuid(['list', 'store'])->name('stores.destroy');
        Route::post('/{list}/templates', [ListStoresController::class, 'storeTemplate'])->whereUuid('list')->name('templates.store');
        Route::delete('/{list}/templates/{template}', [ListStoresController::class, 'destroyTemplate'])->whereUuid(['list', 'template'])->name('templates.destroy');
        Route::post('/{list}/ingredients', AddIngredientsController::class)->whereUuid('list')->name('ingredients');
    });
});

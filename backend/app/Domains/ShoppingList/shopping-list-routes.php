<?php

use App\Domains\ShoppingList\ShoppingListController;
use Illuminate\Support\Facades\Route;

// Shopping list integration (ADR 0063). Owner only: not in RestrictMembers::ALLOWED. Changing the address or token
// needs a recent password confirmation, like the other koppelingen.
Route::middleware(['auth:sanctum'])->prefix('shopping-list')->name('shopping-list.')->group(function (): void {
    Route::get('/', [ShoppingListController::class, 'show'])->middleware('throttle:60,1,shopping-list-read')->name('show');
    Route::middleware('throttle:30,1,shopping-list')->group(function (): void {
        Route::post('/lists', [ShoppingListController::class, 'lists'])->name('lists');
        Route::get('/results/{token}', [ShoppingListController::class, 'result'])->whereUuid('token')->name('result');
        Route::post('/import', [ShoppingListController::class, 'importFromApp'])->name('import');
        Route::post('/items', [ShoppingListController::class, 'send'])->name('send');
        Route::middleware('password.confirm')->group(function (): void {
            Route::put('/', [ShoppingListController::class, 'update'])->name('update');
            Route::delete('/', [ShoppingListController::class, 'destroy'])->name('destroy');
        });
    });
});

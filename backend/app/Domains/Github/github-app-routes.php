<?php

use App\Domains\Github\Http\GithubAppController;
use Illuminate\Support\Facades\Route;

// GitHub koppeling as a GitHub App (ADR 0021). GitHub's redirects land in the SPA (strict session cookies are not
// sent on a cross-site navigation); the SPA passes code/installation id plus state on to these routes.
Route::middleware(['auth:sanctum'])->prefix('github/app')->name('github-app.')->group(function (): void {
    Route::get('/', [GithubAppController::class, 'show'])->middleware('throttle:120,1')->name('show');

    Route::middleware('throttle:10,1,github-app')->group(function (): void {
        Route::post('/created', [GithubAppController::class, 'created'])->name('created');
        Route::post('/install', [GithubAppController::class, 'install'])->name('install');
        Route::post('/installed', [GithubAppController::class, 'installed'])->name('installed');
        Route::post('/permissions', [GithubAppController::class, 'refreshPermissions'])->name('permissions');

        // Creating or removing the koppeling: only after a recent password confirmation.
        Route::middleware('password.confirm')->group(function (): void {
            Route::post('/manifest', [GithubAppController::class, 'manifest'])->name('manifest');
            Route::delete('/', [GithubAppController::class, 'destroy'])->name('destroy');
        });
    });
});

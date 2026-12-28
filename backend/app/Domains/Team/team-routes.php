<?php

use App\Domains\Team\Http\AcceptInvitationController;
use App\Domains\Team\Http\ListUsersController;
use App\Domains\Team\Http\MemberActionController;
use App\Domains\Team\Http\StoreUserController;
use App\Domains\Team\Http\UpdateUserController;
use Illuminate\Support\Facades\Route;

// Accounts (ADR 0026). Owner-only: RestrictMembers does not list these route names for members.
Route::middleware(['auth:sanctum'])->prefix('users')->name('users.')->group(function (): void {
    Route::middleware('throttle:60,1,users-read')->group(function (): void {
        Route::get('/', ListUsersController::class)->name('index');
    });
    // Every change to an account or its projects: only after a recent password confirmation.
    Route::middleware(['password.confirm', 'throttle:20,1,users-write'])->group(function (): void {
        Route::post('/', StoreUserController::class)->name('store');
        Route::patch('/{user}', UpdateUserController::class)->whereUuid('user')->name('update');
        Route::delete('/{user}', [MemberActionController::class, 'destroy'])->whereUuid('user')->name('destroy');
        Route::post('/{user}/invitation', [MemberActionController::class, 'invite'])->whereUuid('user')->name('invite');
        Route::post('/{user}/block', [MemberActionController::class, 'block'])->whereUuid('user')->name('block');
        Route::delete('/{user}/block', [MemberActionController::class, 'unblock'])->whereUuid('user')->name('unblock');
        Route::delete('/{user}/two-factor', [MemberActionController::class, 'resetTwoFactor'])->whereUuid('user')->name('two-factor.reset');
    });
});

// The invited member is not signed in yet: no auth, tight limit per network (FortifyServiceProvider).
Route::middleware('throttle:invitation-accept')->group(function (): void {
    Route::post('invitations/accept', AcceptInvitationController::class)->name('invitations.accept');
});

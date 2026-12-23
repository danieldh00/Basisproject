<?php

use App\Domains\Report\Http\ReportActionController;
use App\Domains\Report\Http\ReportController;
use Illuminate\Support\Facades\Route;

// Meldingen in the dashboard (ADR 0029). Owner and members (RestrictMembers lists the member routes); a builder works
// through MCP only. Visibility per project is checked in Reports::find/list: a report of another project is a 404.
Route::middleware(['auth:sanctum'])->prefix('reports')->name('reports.')->group(function (): void {
    Route::middleware('throttle:120,1,reports-read')->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/waiting', [ReportController::class, 'waiting'])->name('waiting');
        Route::get('/{report}', [ReportController::class, 'show'])->whereUuid('report')->name('show');
    });
    // Images are loaded per <img>: a separate, roomier counter so a conversation with many options still loads.
    Route::middleware('throttle:300,1,reports-images')->group(function (): void {
        Route::get('/{report}/attachments/{attachment}', [ReportController::class, 'attachment'])
            ->whereUuid(['report', 'attachment'])->name('attachment');
    });
    Route::middleware('throttle:30,1,reports-write')->group(function (): void {
        Route::post('/', [ReportActionController::class, 'store'])->name('store');
        Route::post('/{report}/comments', [ReportActionController::class, 'comment'])->whereUuid('report')->name('comment');
        Route::post('/{report}/attachments', [ReportActionController::class, 'attach'])->whereUuid('report')->name('attach');
        Route::post('/{report}/choice', [ReportActionController::class, 'choose'])->whereUuid('report')->name('choose');
        // Akkoord / Niet goed (ADR 0074): the dashboard only and never for a builder. Claude has approve-request (ADR 0094).
        Route::post('/{report}/verdict', [ReportActionController::class, 'verdict'])->whereUuid('report')->name('verdict');
        Route::delete('/{report}/approval', [ReportActionController::class, 'withdraw'])->whereUuid('report')->name('approval.withdraw');
        // Owner only: RestrictMembers does not list this route for members.
        Route::post('/{report}/status', [ReportActionController::class, 'status'])->whereUuid('report')->name('status');
    });
});

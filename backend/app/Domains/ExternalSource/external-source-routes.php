<?php

use App\Domains\ExternalSource\Http\DestroyCredentialsController;
use App\Domains\ExternalSource\Http\DestroyRecordController;
use App\Domains\ExternalSource\Http\DestroySourceController;
use App\Domains\ExternalSource\Http\DismissChangeController;
use App\Domains\ExternalSource\Http\ListChangesController;
use App\Domains\ExternalSource\Http\ListRecordsController;
use App\Domains\ExternalSource\Http\ListSourcesController;
use App\Domains\ExternalSource\Http\RetryChangeController;
use App\Domains\ExternalSource\Http\ShowRecordController;
use App\Domains\ExternalSource\Http\ShowSourceController;
use App\Domains\ExternalSource\Http\StartSourceSyncController;
use App\Domains\ExternalSource\Http\StoreCredentialsController;
use App\Domains\ExternalSource\Http\StoreRecordController;
use App\Domains\ExternalSource\Http\StoreSourceController;
use App\Domains\ExternalSource\Http\UpdateRecordController;
use App\Domains\ExternalSource\Http\UpdateSourceController;
use Illuminate\Support\Facades\Route;

// External sources (ADR 0018). {source} and {change} are UUIDs, {collection} a /meta name, {record} a remote id.
Route::middleware(['auth:sanctum'])->prefix('external-sources')->name('external-sources.')->group(function (): void {
    $collection = '[A-Za-z][A-Za-z0-9_-]{0,63}';
    $record = '[\w.:@-]{1,200}';

    Route::middleware('throttle:120,1,external-read')->group(function () use ($collection, $record): void {
        Route::get('/', ListSourcesController::class)->name('index');
        Route::get('/{source}', ShowSourceController::class)->whereUuid('source')->name('show');
        Route::get('/{source}/changes', ListChangesController::class)->whereUuid('source')->name('changes');
        Route::get('/{source}/collections/{collection}/records', ListRecordsController::class)
            ->whereUuid('source')->where('collection', $collection)->name('records.index');
        Route::get('/{source}/collections/{collection}/records/{record}', ShowRecordController::class)
            ->whereUuid('source')->where(['collection' => $collection, 'record' => $record])->name('records.show');
    });

    Route::middleware('throttle:60,1,external-write')->group(function () use ($collection, $record): void {
        Route::post('/', StoreSourceController::class)->name('store');
        Route::patch('/{source}', UpdateSourceController::class)->whereUuid('source')->name('update');
        Route::delete('/{source}', DestroySourceController::class)->whereUuid('source')->name('destroy');
        Route::post('/{source}/collections/{collection}/records', StoreRecordController::class)
            ->whereUuid('source')->where('collection', $collection)->name('records.store');
        Route::put('/{source}/collections/{collection}/records/{record}', UpdateRecordController::class)
            ->whereUuid('source')->where(['collection' => $collection, 'record' => $record])->name('records.update');
        Route::delete('/{source}/collections/{collection}/records/{record}', DestroyRecordController::class)
            ->whereUuid('source')->where(['collection' => $collection, 'record' => $record])->name('records.destroy');
        Route::post('/{source}/changes/{change}/retry', RetryChangeController::class)->whereUuid(['source', 'change'])->name('changes.retry');
        Route::delete('/{source}/changes/{change}', DismissChangeController::class)->whereUuid(['source', 'change'])->name('changes.dismiss');
    });

    // Token of a source (ADR 0020): only after a recent password confirmation, like the 2FA settings.
    Route::middleware(['password.confirm', 'throttle:10,1,external-credentials'])->group(function (): void {
        Route::put('/{source}/credentials', StoreCredentialsController::class)->whereUuid('source')->name('credentials.store');
        Route::delete('/{source}/credentials', DestroyCredentialsController::class)->whereUuid('source')->name('credentials.destroy');
    });

    // A sync costs requests at the source; the scheduler already syncs every 5 minutes.
    Route::post('/{source}/sync', StartSourceSyncController::class)->whereUuid('source')
        ->middleware('throttle:6,1,external-sync')->name('sync');
});

<?php

use App\Domains\House\Http\HouseCommandController;
use App\Domains\House\Http\HouseConnectionController;
use App\Domains\House\Http\HouseDayController;
use App\Domains\House\Http\HouseDevicesController;
use App\Domains\House\Http\HouseFrameController;
use App\Domains\House\Http\HouseHistoryController;
use App\Domains\House\Http\HouseLightController;
use App\Domains\House\Http\HouseLiveController;
use App\Domains\House\Http\HouseModelController;
use App\Domains\House\Http\HousePlacingController;
use App\Domains\House\Http\HouseRoomController;
use App\Domains\House\Http\HouseStatesController;
use App\Domains\House\Http\UploadHouseLightController;
use App\Domains\House\Http\UploadHouseRoomController;
use Illuminate\Support\Facades\Route;

// Live house page (ADR 0077, 0078, 0080, 0081, 0082, 0092, 0093, 0095, 0102, 0104). Owner only: these names are not in the allow-lists of RestrictMembers.
Route::middleware(['auth:sanctum'])->prefix('house')->name('house.')->group(function (): void {
    Route::get('/live', HouseLiveController::class)->middleware('throttle:300,1,house-live')->name('live');
    Route::get('/connection', [HouseConnectionController::class, 'show'])->middleware('throttle:120,1,house-read')->name('connection.show');
    Route::get('/model', [HouseModelController::class, 'show'])->middleware('throttle:60,1,house-model')->name('model.show');
    Route::get('/room', [HouseRoomController::class, 'show'])->middleware('throttle:60,1,house-room')->name('room.show');
    Route::get('/room/{part}', [HouseRoomController::class, 'part'])->where('part', '[a-z]{1,20}')->middleware('throttle:60,1,house-room-part')->name('room.part');
    Route::get('/light', HouseLightController::class)->middleware('throttle:120,1,house-light')->name('light');
    Route::get('/devices', HouseDevicesController::class)->middleware('throttle:120,1,house-devices')->name('devices');
    Route::get('/states', HouseStatesController::class)->middleware('throttle:300,1,house-states')->name('states');
    Route::get('/history', HouseHistoryController::class)->middleware('throttle:180,1,house-history')->name('history');
    Route::get('/day', HouseDayController::class)->middleware('throttle:180,1,house-day')->name('day');

    Route::post('/commands', HouseCommandController::class)->middleware('throttle:120,1,house-command')->name('commands.store');
    Route::put('/layout/{item}', HousePlacingController::class)->where('item', '[a-z0-9-]{1,40}')->middleware('throttle:300,1,house-layout')->name('layout.store');

    Route::middleware(['password.confirm', 'throttle:10,1,house-write'])->group(function (): void {
        Route::put('/connection', [HouseConnectionController::class, 'store'])->name('connection.store');
        Route::delete('/connection', [HouseConnectionController::class, 'destroy'])->name('connection.destroy');
        Route::put('/model', [HouseModelController::class, 'store'])->name('model.store');
        Route::delete('/model', [HouseModelController::class, 'destroy'])->name('model.destroy');
        Route::post('/room/{part}', [HouseRoomController::class, 'store'])->where('part', '[a-z]{1,20}')->name('room.store');
        Route::delete('/room', [HouseRoomController::class, 'destroy'])->name('room.destroy');
    });
});

// Public on purpose: Caddy asks this before it serves the /huis page, also to a visitor who still has to sign in.
Route::get('/house/frame', HouseFrameController::class)->middleware('throttle:300,1,house-frame')->name('house.frame');

// No session: the owner's own Claude sends a room file with a short-lived ticket, checked in UploadHouseRoomRequest (ADR 0093).
Route::post('/house/room-upload/{part}', UploadHouseRoomController::class)->where('part', '[a-z]{1,20}')->middleware('throttle:20,1,house-room-upload')->name('house.room.upload');

// The same for a package that the server computes the light of a room from (ADR 0104), checked in UploadHouseLightRequest.
Route::post('/house/light-upload/{part}', UploadHouseLightController::class)->where('part', '[a-z0-9]{1,20}')->middleware('throttle:60,1,house-light-upload')->name('house.light.upload');

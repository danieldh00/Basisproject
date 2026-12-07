<?php

use App\Domains\Search\SearchController;
use Illuminate\Support\Facades\Route;

// Typing in the search field calls this often: a generous own counter, separate from the list routes.
Route::middleware(['auth:sanctum', 'throttle:240,1,search'])->get('/search', SearchController::class)->name('search');

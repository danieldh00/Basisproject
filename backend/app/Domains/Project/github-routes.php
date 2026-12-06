<?php

use App\Domains\Project\StartGithubSyncController;
use Illuminate\Support\Facades\Route;

// A sync costs a GitHub API call; the scheduler already syncs every 5 minutes, so a few manual ones are plenty.
Route::middleware(['auth:sanctum', 'throttle:6,1,github-sync'])->group(function (): void {
    Route::post('projects/{project}/github-sync', StartGithubSyncController::class)->whereUuid('project')->name('projects.github-sync');
});

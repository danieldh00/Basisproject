<?php

namespace App\Domains\Github\App;

use App\Domains\Github\GithubAuth;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * "Rechten opnieuw controleren" (ADR 0022): after the owner accepted new permissions on GitHub, fetch a fresh
 * installation token, which records what the installation may do now. Runs in the queue (egress).
 */
final class RefreshGithubPermissionsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 60;

    public function handle(GithubAuth $auth): void
    {
        try {
            $auth->refreshPermissions();
        } catch (GithubSyncFailed $e) {
            Log::warning('GitHub permissions refresh failed', ['reason' => $e->getMessage()]);
        }
    }
}

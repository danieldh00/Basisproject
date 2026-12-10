<?php

namespace App\Domains\Status;

use App\Domains\Github\GithubActivityClient;
use App\Domains\Github\GithubAuth;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the latest release and the head of the default branch of this app's own (public) repository in the queue worker
 * (the app container has no egress) and keeps them in the cache for Instellingen → Versie (ADR 0044). Uses the GitHub App
 * token when there is one, else reads anonymously: the repository is public. A failed check keeps the previous answer
 * and records the reason.
 */
final class CheckLatestVersionJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function handle(GithubAuth $auth, GithubActivityClient $client): void
    {
        $repo = config()->string('app.repository');
        $previous = AppVersion::latest();
        try {
            $token = $this->token($auth);
            $branch = $client->defaultBranch($token, $repo);
            $commit = $client->commits($token, $repo, $branch)[0] ?? null;
            $release = $client->latestRelease($token, $repo);
        } catch (GithubSyncFailed $e) {
            Cache::forever(AppVersion::CACHE_KEY, [
                'release' => $previous['release'] ?? null,
                'head' => $previous['head'] ?? null,
                'checked_at' => now()->toIso8601String(),
                'error' => $e->reason->value,
            ]);

            return;
        }

        Cache::forever(AppVersion::CACHE_KEY, [
            'release' => $release,
            'head' => $commit === null ? null : ['sha' => $commit['sha'], 'url' => $commit['url'], 'at' => $commit['at']],
            'checked_at' => now()->toIso8601String(),
            'error' => null,
        ]);
    }

    /** The installation token, or null to read anonymously when none is set up. */
    private function token(GithubAuth $auth): ?string
    {
        try {
            return $auth->token();
        } catch (GithubSyncFailed $e) {
            if ($e->reason === GithubSyncError::NoToken) {
                return null;
            }
            throw $e;
        }
    }
}

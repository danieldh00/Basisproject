<?php

namespace App\Domains\Github\App;

use App\Domains\Github\GithubAppClient;
use App\Domains\Github\GithubJwt;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * After "Ontkoppelen": removes the installation at GitHub, so the app can no longer read anything. The app row is
 * already gone, so the job carries what it needs; its payload is encrypted. Best effort: a failure is logged and
 * the owner can still remove the app on GitHub.
 */
final class UninstallGithubAppJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly string $clientId,
        #[SensitiveParameter] public readonly string $privateKey,
        public readonly int $installationId,
    ) {}

    public function handle(GithubAppClient $client): void
    {
        try {
            $client->uninstall(GithubJwt::make($this->clientId, $this->privateKey), $this->installationId);
        } catch (GithubSyncFailed $e) {
            // Temporary trouble: let the queue try again (tries/backoff); anything else is final.
            if (in_array($e->reason, [GithubSyncError::Unreachable, GithubSyncError::RateLimited], true) && $this->attempts() < $this->tries) {
                throw $e;
            }
            Log::warning('GitHub-installatie verwijderen mislukt', ['reason' => $e->reason->value]);
        }
    }
}

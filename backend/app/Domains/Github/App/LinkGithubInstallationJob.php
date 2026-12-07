<?php

namespace App\Domains\Github\App;

use App\Domains\Audit\AuditLog;
use App\Domains\Github\GithubApp;
use App\Domains\Github\GithubAppClient;
use App\Domains\Github\GithubAuth;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks with GitHub, as the app, that the installation id from the redirect belongs to this app, then stores it
 * and announces it (GithubInstallationLinked). An id of another app is refused (not_found).
 */
final class LinkGithubInstallationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $installationId, public readonly ?string $userId) {}

    public function handle(GithubAppClient $client, GithubAuth $auth, AuditLog $audit): void
    {
        $app = GithubApp::query()->select(['id', 'app_id', 'client_id', 'private_key'])->first();
        if ($app === null) {
            GithubAppFlow::fail(GithubSyncError::NotFound);

            return;
        }
        try {
            $installation = $client->installation($auth->appJwt($app), $this->installationId);
            if ($installation['app_id'] !== $app->app_id) {
                throw new GithubSyncFailed(GithubSyncError::NotFound, 'installation of another app');
            }
        } catch (GithubSyncFailed $e) {
            Log::warning('GitHub-installatie koppelen mislukt', ['reason' => $e->reason->value]);
            GithubAppFlow::fail($e->reason);

            return;
        }

        $app->installation_id = $this->installationId;
        $app->installation_account = $installation['account'];
        $app->installation_url = $installation['html_url'];
        $app->installed_at = now()->toImmutable();
        $app->save();
        GithubAuth::forgetToken();
        $audit->record('github_app.installed', $this->userId, ['account' => $installation['account']]);
        GithubAppFlow::done();
        GithubInstallationLinked::dispatch();
    }

    /** An unexpected error (database, decryption): end the flow, so the screen does not wait for nothing. */
    public function failed(?Throwable $e): void
    {
        Log::error('GitHub App-stap mislukt', ['job' => self::class, 'error' => $e === null ? null : $e::class]);
        GithubAppFlow::fail(GithubSyncError::InvalidResponse);
    }
}

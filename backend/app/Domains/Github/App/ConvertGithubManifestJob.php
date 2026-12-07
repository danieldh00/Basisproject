<?php

namespace App\Domains\Github\App;

use App\Domains\Audit\AuditLog;
use App\Domains\Github\GithubApp;
use App\Domains\Github\GithubAppClient;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * Turns the one-time manifest code into the GitHub App and stores it, secrets encrypted (ADR 0021). In the queue:
 * the only container with egress. The payload is encrypted, the code is valid for one hour and only once.
 */
final class ConvertGithubManifestJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(#[SensitiveParameter] public readonly string $code, public readonly ?string $userId) {}

    public function handle(GithubAppClient $client, AuditLog $audit): void
    {
        if (GithubApp::query()->exists()) {
            GithubAppFlow::done();

            return;
        }
        try {
            $app = $client->convertManifest($this->code);
        } catch (GithubSyncFailed $e) {
            Log::warning('GitHub App aanmaken mislukt', ['reason' => $e->reason->value]);
            GithubAppFlow::fail($e->reason);

            return;
        }

        GithubApp::query()->create([
            'app_id' => $app['id'], 'slug' => $app['slug'], 'name' => $app['name'], 'owner_login' => $app['owner'],
            'html_url' => $app['html_url'], 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'],
            'private_key' => $app['pem'], 'webhook_secret' => $app['webhook_secret'],
        ]);
        $audit->record('github_app.created', $this->userId, ['app' => $app['slug']]);
        GithubAppFlow::done();
    }

    /** An unexpected error (database, decryption): end the flow, so the screen does not wait for nothing. */
    public function failed(?Throwable $e): void
    {
        Log::error('GitHub App-stap mislukt', ['job' => self::class, 'error' => $e === null ? null : $e::class]);
        GithubAppFlow::fail(GithubSyncError::InvalidResponse);
    }
}

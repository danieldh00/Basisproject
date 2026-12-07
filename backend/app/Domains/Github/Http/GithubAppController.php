<?php

namespace App\Domains\Github\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Github\App\ConvertGithubManifestJob;
use App\Domains\Github\App\GithubAppFlow;
use App\Domains\Github\App\LinkGithubInstallationJob;
use App\Domains\Github\App\RefreshGithubPermissionsJob;
use App\Domains\Github\App\UninstallGithubAppJob;
use App\Domains\Github\GithubApp;
use App\Domains\Github\GithubAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The GitHub koppeling (ADR 0021) in five steps: status, start creating the app (manifest), finish creating it,
 * start installing it (pick repositories on GitHub), finish installing it; plus disconnecting. Everything that talks
 * to GitHub runs in the queue; these actions only check, store and queue.
 */
final class GithubAppController
{
    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => GithubAppStatus::current()]);
    }

    /** The form the SPA posts to GitHub: GitHub shows the app with its permissions and creates it on one click. */
    public function manifest(Request $request): JsonResponse
    {
        $this->refuseWhen(GithubApp::query()->exists(), 'github.app_exists');
        $state = GithubAppState::issue($request, GithubAppState::MANIFEST);

        return new JsonResponse(['data' => [
            'action' => 'https://github.com/settings/apps/new?state='.rawurlencode($state),
            'manifest' => json_encode(GithubManifest::make(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]]);
    }

    public function created(CompleteManifestRequest $request): JsonResponse
    {
        GithubAppState::consume($request, GithubAppState::MANIFEST, $request->string('state')->toString());
        $this->refuseWhen(GithubApp::query()->exists(), 'github.app_exists');
        GithubAppFlow::start(GithubAppFlow::CREATING);
        ConvertGithubManifestJob::dispatch($request->string('code')->toString(), self::userId($request));

        return new JsonResponse(['data' => GithubAppStatus::current()], 202);
    }

    /** Where to install the app; GitHub sends the owner back with the installation id and this state. */
    public function install(Request $request): JsonResponse
    {
        $app = GithubApp::query()->select(['id', 'slug'])->first();
        $this->refuseWhen($app === null, 'github.app_missing');
        /** @var GithubApp $app */
        $state = GithubAppState::issue($request, GithubAppState::INSTALL);

        return new JsonResponse(['data' => ['url' => $app->installUrl($state)]]);
    }

    public function installed(CompleteInstallRequest $request): JsonResponse
    {
        GithubAppState::consume($request, GithubAppState::INSTALL, $request->string('state')->toString());
        $this->refuseWhen(! GithubApp::query()->exists(), 'github.app_missing');
        GithubAppFlow::start(GithubAppFlow::INSTALLING);
        LinkGithubInstallationJob::dispatch($request->integer('installation_id'), self::userId($request));

        return new JsonResponse(['data' => GithubAppStatus::current()], 202);
    }

    /** "Rechten opnieuw controleren": queues a fresh installation token, which records the granted permissions. */
    public function refreshPermissions(): JsonResponse
    {
        $this->refuseWhen(! GithubApp::query()->whereNotNull('installation_id')->exists(), 'github.app_missing');
        RefreshGithubPermissionsJob::dispatch();

        return new JsonResponse(['data' => GithubAppStatus::current()], 202);
    }

    /**
     * Forgets the app and its secrets and uninstalls it at GitHub (queued). Projects and tasks stay; the issue sync
     * stops (or uses the file fallback). The app itself can be deleted on GitHub via its settings page.
     */
    public function destroy(Request $request, AuditLog $audit): JsonResponse
    {
        $app = GithubApp::query()->select(['id', 'slug', 'client_id', 'private_key', 'installation_id'])->first();
        if ($app !== null) {
            if ($app->installation_id !== null) {
                UninstallGithubAppJob::dispatch($app->client_id, $app->private_key, $app->installation_id);
            }
            $app->delete();
            GithubAuth::forgetToken();
            GithubAppFlow::done();
            $audit->record('github_app.deleted', self::userId($request), ['app' => $app->slug]);
        }

        return new JsonResponse(['data' => GithubAppStatus::current()]);
    }

    private function refuseWhen(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['app' => __($message)]);
        }
    }

    private static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

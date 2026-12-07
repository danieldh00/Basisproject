<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * The token for reading GitHub (ADR 0021): an installation token of the GitHub App when it is installed (one hour,
 * cached encrypted until shortly before it expires), else the fine-grained token from the file fallback (ADR 0017).
 * Only the queue calls this; the app container has no egress.
 */
final class GithubAuth
{
    private const string CACHE_KEY = 'github:installation-token';

    public function __construct(private readonly GithubAppClient $client) {}

    /**
     * @throws GithubSyncFailed no_token when neither the app nor the file gives a token
     */
    public function token(): string
    {
        $app = GithubApp::query()->select(['id', 'client_id', 'private_key', 'installation_id'])->first();
        if ($app !== null && $app->installation_id !== null) {
            return $this->installationToken($app, $app->installation_id);
        }

        $fallback = config()->string('services.github.token');
        if ($fallback === '') {
            throw new GithubSyncFailed(GithubSyncError::NoToken);
        }

        return $fallback;
    }

    /** Whether the GitHub App is installed (then the token is an installation token limited to its repositories). */
    public function hasInstallation(): bool
    {
        return GithubApp::query()->whereNotNull('installation_id')->exists();
    }

    /** A JWT as the app itself, for the installation and uninstall calls. */
    public function appJwt(GithubApp $app): string
    {
        return GithubJwt::make($app->client_id, $app->private_key);
    }

    /**
     * Fetches a fresh installation token, which records the granted permissions. After the owner accepted new
     * permissions on GitHub, the cached token still carries the old ones; this replaces it.
     *
     * @throws GithubSyncFailed
     */
    public function refreshPermissions(): void
    {
        self::forgetToken();
        if ($this->hasInstallation()) {
            $this->token();
        }
    }

    /** Drops the cached installation token (after a new installation or disconnecting). */
    public static function forgetToken(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function installationToken(GithubApp $app, int $installationId): string
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_string($cached)) {
            try {
                $data = json_decode(Crypt::decryptString($cached), true);
            } catch (DecryptException) {
                // Rotated APP_KEY or a damaged entry: treat as a miss and fetch a fresh token.
                self::forgetToken();
                $data = null;
            }
            if (is_array($data) && ($data['installation'] ?? null) === $installationId && is_string($data['token'] ?? null)) {
                return $data['token'];
            }
        }

        $token = $this->client->accessToken($this->appJwt($app), $installationId);
        // Every fresh token says which permissions the installation has; the Koppelingen screen shows what is missing.
        // Without a permissions object in the answer the last known state stays.
        if ($token['permissions'] !== null) {
            GithubApp::query()->whereKey($app->id)->update([
                'permissions' => json_encode($token['permissions'], JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT),
                'permissions_checked_at' => CarbonImmutable::now(),
            ]);
        }
        // Renew five minutes early, so a sync never starts with a token that expires halfway.
        $until = $token['expires_at']->subMinutes(5);
        if ($until->isAfter(CarbonImmutable::now())) {
            Cache::put(self::CACHE_KEY, Crypt::encryptString(json_encode(['installation' => $installationId, 'token' => $token['token']], JSON_THROW_ON_ERROR)), $until);
        }

        return $token['token'];
    }
}

<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use SensitiveParameter;

/**
 * Calls GitHub as or for the GitHub App (ADR 0021): turn the manifest code into an app, check an installation,
 * get an installation token, list the installed repositories and uninstall. Every answer is validated.
 */
final class GithubAppClient
{
    /** Enough for a personal account; a listing never runs away. */
    private const int MAX_PAGES = 10;

    public function __construct(private readonly GithubHttp $http) {}

    /**
     * Exchanges the one-time code from the manifest flow for the new app and its secrets (valid for one hour).
     *
     * @return array{id: int, slug: string, name: string, owner: string, html_url: string, client_id: string, client_secret: string, pem: string, webhook_secret: string|null}
     *
     * @throws GithubSyncFailed
     */
    public function convertManifest(string $code): array
    {
        $body = GithubHttp::object($this->http->send('POST', '/app-manifests/'.rawurlencode($code).'/conversions', null));
        $validator = Validator::make($body, [
            'id' => ['required', 'integer', 'min:1'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'name' => ['required', 'string', 'max:100'],
            'owner.login' => ['required', 'string', 'max:100'],
            'html_url' => ['required', 'string', 'max:300', 'starts_with:https://github.com/'],
            'client_id' => ['required', 'string', 'max:80'],
            'client_secret' => ['required', 'string', 'max:200'],
            'pem' => ['required', 'string', 'max:8000', 'starts_with:-----BEGIN'],
            'webhook_secret' => ['nullable', 'string', 'max:200'],
        ]);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'manifest: '.implode(', ', $validator->errors()->keys()));
        }
        /** @var array{id: int, slug: string, name: string, owner: array{login: string}, html_url: string, client_id: string, client_secret: string, pem: string, webhook_secret?: string|null} $valid */
        $valid = $validator->validated();

        return [
            'id' => $valid['id'], 'slug' => $valid['slug'], 'name' => $valid['name'], 'owner' => $valid['owner']['login'],
            'html_url' => $valid['html_url'], 'client_id' => $valid['client_id'], 'client_secret' => $valid['client_secret'],
            'pem' => $valid['pem'], 'webhook_secret' => $valid['webhook_secret'] ?? null,
        ];
    }

    /**
     * An installation of this app: the account it is installed on and its settings page.
     *
     * @return array{app_id: int, account: string, html_url: string}
     *
     * @throws GithubSyncFailed not_found when it is not an installation of this app
     */
    public function installation(#[SensitiveParameter] string $jwt, int $installationId): array
    {
        $body = GithubHttp::object($this->http->send('GET', "/app/installations/{$installationId}", $jwt));
        $validator = Validator::make($body, [
            'app_id' => ['required', 'integer'],
            'account.login' => ['required', 'string', 'max:100'],
            'html_url' => ['required', 'string', 'max:300', 'starts_with:https://github.com/'],
        ]);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'installation');
        }
        /** @var array{app_id: int, account: array{login: string}, html_url: string} $valid */
        $valid = $validator->validated();

        return ['app_id' => $valid['app_id'], 'account' => $valid['account']['login'], 'html_url' => $valid['html_url']];
    }

    /**
     * A one-hour token for the installation, limited to the repositories and read permissions it was given.
     *
     * @return array{token: string, expires_at: CarbonImmutable, permissions: array<string, string>|null}
     *
     * @throws GithubSyncFailed
     */
    public function accessToken(#[SensitiveParameter] string $jwt, int $installationId): array
    {
        $body = GithubHttp::object($this->http->send('POST', "/app/installations/{$installationId}/access_tokens", $jwt));
        $token = $body['token'] ?? null;
        $expiresAt = $body['expires_at'] ?? null;
        if (! is_string($token) || $token === '' || strlen($token) > 4096 || ! is_string($expiresAt)
            || Validator::make(['t' => $expiresAt], ['t' => 'date'])->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'access token');
        }

        return ['token' => $token, 'expires_at' => CarbonImmutable::parse($expiresAt), 'permissions' => GithubPermissions::clean($body['permissions'] ?? null)];
    }

    /**
     * The repositories the owner gave the installation access to.
     *
     * @return list<array{id: int, full_name: string, name: string, description: string|null}>
     *
     * @throws GithubSyncFailed
     */
    public function repositories(#[SensitiveParameter] string $installationToken): array
    {
        $repositories = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $body = GithubHttp::object($this->http->send('GET', '/installation/repositories', $installationToken, ['per_page' => 100, 'page' => $page]));
            $items = $body['repositories'] ?? null;
            if (! is_array($items) || ! array_is_list($items)) {
                throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'repositories');
            }
            foreach ($items as $item) {
                $repositories[] = $this->repository($item);
            }
            if (count($items) < 100) {
                break;
            }
        }

        return $repositories;
    }

    /**
     * Removes the installation at GitHub (on "Ontkoppelen"). Already gone counts as done.
     *
     * @throws GithubSyncFailed
     */
    public function uninstall(#[SensitiveParameter] string $jwt, int $installationId): void
    {
        try {
            $this->http->send('DELETE', "/app/installations/{$installationId}", $jwt);
        } catch (GithubSyncFailed $e) {
            if ($e->reason !== GithubSyncError::NotFound) {
                throw $e;
            }
        }
    }

    /**
     * @return array{id: int, full_name: string, name: string, description: string|null}
     */
    private function repository(mixed $item): array
    {
        $validator = Validator::make(is_array($item) ? $item : [], [
            'id' => ['required', 'integer', 'min:1'],
            'full_name' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]{0,38}\/[A-Za-z0-9._-]{1,100}$/'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'repository');
        }
        /** @var array{id: int, full_name: string, name: string, description?: string|null} $valid */
        $valid = $validator->validated();
        $description = isset($valid['description']) ? mb_substr(trim($valid['description']), 0, 2000) : null;

        return ['id' => $valid['id'], 'full_name' => $valid['full_name'], 'name' => $valid['name'], 'description' => $description === '' ? null : $description];
    }
}

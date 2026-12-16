<?php

namespace App\Domains\RepoContext;

use App\Domains\Github\GithubHttp;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;

/**
 * The GitHub reads behind a snapshot (ADR 0052): the file tree, the commit a branch points to and single files.
 * Read-only; the token comes from the caller. Only the queue calls this (the app container has no egress).
 */
final class RepoSnapshotClient
{
    public function __construct(private readonly GithubHttp $http) {}

    /**
     * The whole file tree of a branch.
     *
     * @return array{sha: string, paths: list<string>, truncated: bool}
     *
     * @throws GithubSyncFailed an empty repository answers not_found
     */
    public function tree(string $token, string $repo, string $branch): array
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/git/trees/".rawurlencode($branch), $token, ['recursive' => 1]));
        } catch (GithubSyncFailed $e) {
            // An empty repository has no tree (409).
            throw $e->status === 409 ? new GithubSyncFailed(GithubSyncError::NotFound, 'empty repository', 409) : $e;
        }
        $sha = $body['sha'] ?? null;
        $tree = $body['tree'] ?? null;
        if (! is_string($sha) || preg_match('/^[0-9a-f]{40}$/', $sha) !== 1 || ! is_array($tree)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'tree');
        }
        $paths = [];
        foreach ($tree as $entry) {
            if (is_array($entry) && ($entry['type'] ?? null) === 'blob' && is_string($entry['path'] ?? null)) {
                $paths[] = $entry['path'];
            }
        }

        return ['sha' => $sha, 'paths' => $paths, 'truncated' => ($body['truncated'] ?? false) === true];
    }

    /**
     * The commit a branch points to; null when GitHub does not say (a detail, not worth failing the run for).
     *
     * @throws GithubSyncFailed only for a rate limit or a refused permission
     */
    public function commit(string $token, string $repo, string $branch): ?string
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/git/ref/heads/".$this->encode($branch), $token));
        } catch (GithubSyncFailed $e) {
            if ($e->stopsRun()) {
                throw $e;
            }

            return null;
        }
        $sha = data_get($body, 'object.sha');

        return is_string($sha) && preg_match('/^[0-9a-f]{40}$/', $sha) === 1 ? $sha : null;
    }

    /**
     * The text of one file, or null when it is gone, too large or not text.
     *
     * @throws GithubSyncFailed
     */
    public function file(string $token, string $repo, string $branch, string $path): ?string
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/contents/".$this->encode($path), $token, ['ref' => $branch]));
        } catch (GithubSyncFailed $e) {
            if ($e->reason === GithubSyncError::NotFound) {
                return null;
            }
            throw $e;
        }
        $content = $body['content'] ?? null;
        $size = $body['size'] ?? null;
        if (($body['encoding'] ?? null) !== 'base64' || ! is_string($content) || ! is_int($size) || $size > RepoSnapshotBuilder::MAX_DOC_BYTES) {
            return null;
        }
        $text = base64_decode(str_replace(["\n", "\r"], '', $content), true);

        return is_string($text) ? $text : null;
    }

    private function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}

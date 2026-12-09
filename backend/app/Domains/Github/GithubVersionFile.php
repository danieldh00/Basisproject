<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;

/**
 * The version a repository declares in a manifest file, for repositories without GitHub releases (ADR 0022, aanvulling
 * 2026-12-09). Some projects release by bumping a version in a file on the default branch (a Home Assistant add-on's
 * config.yaml, a package.json) instead of tagging. Looks for such a file in the top three levels, a Home Assistant
 * config.yaml first (that is the version users get), then package.json, composer.json and pyproject.toml, shallowest
 * first. Read-only; the token comes from the caller.
 */
final class GithubVersionFile
{
    /** Manifest files that may declare a version; lower rank wins. */
    private const array RANKS = ['config.yaml' => 0, 'config.yml' => 0, 'package.json' => 1, 'composer.json' => 1, 'pyproject.toml' => 1];

    /** Files read at most per repository: each one is a request. */
    private const int MAX_CANDIDATES = 4;

    /** Larger files are no manifest. */
    private const int MAX_BYTES = 200_000;

    /** Folders whose manifests say nothing about the product; also every dot folder (.circleci/config.yml has `version: 2.1`). */
    private const string SKIP = '#(^|/)(node_modules|vendor|tests?|fixtures?|examples?|docs?|\.[^/]+)/#i';

    /** The release_url column is varchar(500). */
    private const int MAX_URL = 500;

    public function __construct(private readonly GithubHttp $http) {}

    /**
     * The declared version with the file it came from and the commit that last changed that file, or null when no
     * manifest declares a usable version.
     *
     * @return array{version: string, path: string, url: string, at: string|null, sha: string|null}|null
     *
     * @throws GithubSyncFailed
     */
    public function find(string $token, string $repo, string $branch): ?array
    {
        foreach ($this->candidates($token, $repo, $branch) as $path) {
            $version = $this->versionIn($token, $repo, $branch, $path);
            if ($version === null) {
                continue;
            }
            $url = 'https://github.com/'.$repo.'/blob/'.rawurlencode($branch).'/'.implode('/', array_map(rawurlencode(...), explode('/', $path)));
            if (strlen($url) > self::MAX_URL) {
                continue;
            }
            $commit = $this->lastCommit($token, $repo, $branch, $path);

            return [
                'version' => $version,
                'path' => $path,
                'url' => $url,
                'at' => $commit['at'] ?? null,
                'sha' => $commit['sha'] ?? null,
            ];
        }

        return null;
    }

    /**
     * Paths of manifest files in the top three levels of the branch, best first.
     *
     * @return list<string>
     *
     * @throws GithubSyncFailed
     */
    private function candidates(string $token, string $repo, string $branch): array
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/git/trees/".rawurlencode($branch), $token, ['recursive' => 1]));
        } catch (GithubSyncFailed $e) {
            // An empty repository has no tree (409); a branch without one answers 404.
            if ($e->status === 409 || $e->reason === GithubSyncError::NotFound) {
                return [];
            }
            throw $e;
        }
        $tree = $body['tree'] ?? null;
        if (! is_array($tree)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'tree');
        }

        $found = [];
        foreach ($tree as $entry) {
            $path = is_array($entry) && ($entry['type'] ?? null) === 'blob' ? ($entry['path'] ?? null) : null;
            if (! is_string($path) || strlen($path) > 300 || preg_match(self::SKIP, $path) === 1) {
                continue;
            }
            $depth = substr_count($path, '/');
            $rank = self::RANKS[basename($path)] ?? null;
            if ($rank !== null && $depth <= 2) {
                $found[] = ['path' => $path, 'rank' => $rank, 'depth' => $depth];
            }
        }
        usort($found, static fn (array $left, array $right): int => [$left['rank'], $left['depth'], $left['path']] <=> [$right['rank'], $right['depth'], $right['path']]);

        return array_slice(array_column($found, 'path'), 0, self::MAX_CANDIDATES);
    }

    /** @throws GithubSyncFailed */
    private function versionIn(string $token, string $repo, string $branch, string $path): ?string
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/contents/".implode('/', array_map(rawurlencode(...), explode('/', $path))), $token, ['ref' => $branch]));
        } catch (GithubSyncFailed $e) {
            if ($e->reason === GithubSyncError::NotFound) {
                return null;
            }
            throw $e;
        }
        $content = $body['content'] ?? null;
        $size = $body['size'] ?? null;
        if (($body['encoding'] ?? null) !== 'base64' || ! is_string($content) || ! is_int($size) || $size > self::MAX_BYTES) {
            return null;
        }
        $text = base64_decode(str_replace(["\n", "\r"], '', $content), true);

        return is_string($text) ? self::parse(basename($path), $text) : null;
    }

    /**
     * The top-level version of a manifest: "version" in JSON, a non-indented `version:` (YAML) or `version =` in the
     * [project] or [tool.poetry] table (TOML).
     * Only a version number counts; 0.0.0 is a placeholder, not a release.
     */
    public static function parse(string $file, string $text): ?string
    {
        if (str_ends_with($file, '.json')) {
            $data = json_decode($text, true);
            $version = is_array($data) ? ($data['version'] ?? null) : null;
        } elseif (str_ends_with($file, '.toml')) {
            $version = self::tomlVersion($text);
        } else {
            $version = preg_match('/^version\s*:\s*["\']?([^"\'\s#]+)/m', $text, $match) === 1 ? $match[1] : null;
        }
        if (! is_string($version) || preg_match('/^v?\d+(\.\d+){1,3}([-+][0-9A-Za-z.-]{1,40})?$/', $version) !== 1) {
            return null;
        }
        $version = ltrim($version, 'v');

        return $version === '0.0.0' ? null : $version;
    }

    /** `version = "…"` of pyproject.toml, only in [project] or [tool.poetry]: another table may have its own version. */
    private static function tomlVersion(string $text): ?string
    {
        $table = '';
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (preg_match('/^\s*\[([^\]]+)\]\s*$/', $line, $header) === 1) {
                $table = trim($header[1]);
            } elseif (in_array($table, ['project', 'tool.poetry'], true) && preg_match('/^version\s*=\s*["\']([^"\']+)["\']/', $line, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /**
     * The newest commit on the branch that changed the file: when the version was set.
     *
     * @return array{sha: string, at: string}|null
     *
     * @throws GithubSyncFailed
     */
    private function lastCommit(string $token, string $repo, string $branch, string $path): ?array
    {
        try {
            $body = $this->http->send('GET', "/repos/{$repo}/commits", $token, ['sha' => $branch, 'path' => $path, 'per_page' => 1])->json();
        } catch (GithubSyncFailed $e) {
            // The time is a detail; the version found is kept. A rate limit or refused permission still counts.
            if ($e->reason === GithubSyncError::RateLimited || ($e->reason === GithubSyncError::Unauthorized && $e->status === 403)) {
                throw $e;
            }

            return null;
        }
        $first = is_array($body) && array_is_list($body) ? ($body[0] ?? null) : null;
        $sha = is_array($first) ? ($first['sha'] ?? null) : null;
        $at = is_array($first) ? data_get($first, 'commit.committer.date') : null;
        if (! is_string($sha) || preg_match('/^[0-9a-f]{40}$/', $sha) !== 1 || ! is_string($at) || strtotime($at) === false) {
            return null;
        }

        return ['sha' => $sha, 'at' => CarbonImmutable::parse($at)->utc()->toIso8601ZuluString()];
    }
}

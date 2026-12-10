<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * Reads the activity of one repository from the GitHub REST API (ADR 0022): default branch, latest commits, open pull
 * requests, the state of the CI runs on the latest commit and the latest release. Read-only; the token comes from
 * GithubAuth. Every answer is validated, and lists are cut to what the screen shows.
 */
final class GithubActivityClient
{
    /** Items per list the screen shows. */
    public const int LIST_SIZE = 5;

    public function __construct(private readonly GithubAuth $auth, private readonly GithubHttp $http) {}

    /** @throws GithubSyncFailed */
    public function token(): string
    {
        return $this->auth->token();
    }

    /**
     * The default branch; not_found when the repository is gone or not shared with the installation.
     *
     * @throws GithubSyncFailed
     */
    public function defaultBranch(?string $token, string $repo): string
    {
        $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}", $token));
        $branch = $body['default_branch'] ?? null;
        if (! is_string($branch) || $branch === '' || strlen($branch) > 255) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'default_branch');
        }

        return $branch;
    }

    /**
     * The latest commits on $branch, newest first.
     *
     * @return list<array{sha: string, message: string, author: string|null, at: string, url: string}>
     *
     * @throws GithubSyncFailed
     */
    public function commits(?string $token, string $repo, string $branch): array
    {
        try {
            $items = $this->list($token, "/repos/{$repo}/commits", ['sha' => $branch, 'per_page' => self::LIST_SIZE]);
        } catch (GithubSyncFailed $e) {
            // An empty repository (no commit yet) answers 409 "Git Repository is empty".
            if ($e->status === 409) {
                return [];
            }
            throw $e;
        }

        return array_map(function (array $item): array {
            $valid = $this->validate($item, [
                'sha' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
                'html_url' => ['required', 'string', 'max:500', 'starts_with:https://github.com/'],
                'commit.message' => ['present', 'string'], // may be empty (--allow-empty-message)
                'commit.committer.date' => ['required', 'date'],
                'author.login' => ['nullable', 'string', 'max:100'],
                'commit.author.name' => ['nullable', 'string'],
            ], 'commit');

            $name = self::optional($valid, 'commit.author.name');

            return [
                'sha' => self::text($valid, 'sha'),
                'message' => self::firstLine(self::text($valid, 'commit.message')),
                'author' => self::optional($valid, 'author.login') ?? ($name === null ? null : mb_substr($name, 0, 100)),
                'at' => self::time(self::text($valid, 'commit.committer.date')),
                'url' => self::text($valid, 'html_url'),
            ];
        }, array_slice($items, 0, self::LIST_SIZE));
    }

    /**
     * Open pull requests: how many (up to 100) and the most recently updated few.
     *
     * @return array{count: int, items: list<array{number: int, title: string, draft: bool, author: string|null, at: string, url: string}>}
     *
     * @throws GithubSyncFailed
     */
    public function openPulls(string $token, string $repo): array
    {
        $items = $this->list($token, "/repos/{$repo}/pulls", ['state' => 'open', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => 100]);
        $pulls = array_map(function (array $item): array {
            $valid = $this->validate($item, [
                'number' => ['required', 'integer:strict', 'min:1'],
                'title' => ['required', 'string'],
                'draft' => ['nullable', 'boolean'],
                'user.login' => ['nullable', 'string', 'max:100'],
                'updated_at' => ['required', 'date'],
                'html_url' => ['required', 'string', 'max:500', 'starts_with:https://github.com/'],
            ], 'pull');

            $number = data_get($valid, 'number');

            return [
                'number' => is_int($number) ? $number : throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'pull.number'),
                'title' => self::firstLine(self::text($valid, 'title')),
                'draft' => data_get($valid, 'draft') === true,
                'author' => self::optional($valid, 'user.login'),
                'at' => self::time(self::text($valid, 'updated_at')),
                'url' => self::text($valid, 'html_url'),
            ];
        }, array_slice($items, 0, self::LIST_SIZE));

        return ['count' => count($items), 'items' => $pulls];
    }

    /**
     * The combined state of the workflow runs on the newest commit of $branch that has runs:
     * failure when one failed (conclusion failure, timed_out, startup_failure or anything unknown), pending while one runs or
     * waits for approval (action_required), success when all passed (skipped/neutral/cancelled/stale count as passed: such a
     * run was stopped or superseded, it says nothing about the code), none without runs or when none of them really ran (only cancelled/stale/skipped/neutral).
     * The URL points at the failed run, else the newest.
     *
     * @return array{state: string, url: string|null, at: string|null}
     *
     * @throws GithubSyncFailed
     */
    public function ciState(string $token, string $repo, string $branch): array
    {
        $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/actions/runs", $token, ['branch' => $branch, 'per_page' => 30, 'exclude_pull_requests' => 'true']));
        $runs = $body['workflow_runs'] ?? null;
        if (! is_array($runs) || ! array_is_list($runs)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'workflow_runs');
        }
        $runs = array_map(fn (mixed $run): array => $this->validate(is_array($run) ? $run : [], [
            'head_sha' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            'status' => ['required', 'string', 'max:30'],
            'conclusion' => ['nullable', 'string', 'max:30'],
            'html_url' => ['required', 'string', 'max:500', 'starts_with:https://github.com/'],
            'updated_at' => ['required', 'date'],
            'event' => ['nullable', 'string', 'max:50'],
        ], 'run'), $runs);
        // The branch filter matches head_branch, so a pull request from a fork whose branch has the same name slips in.
        $runs = array_values(array_filter($runs, fn (array $run): bool => ! in_array(self::optional($run, 'event'), ['pull_request', 'pull_request_target'], true)));
        if ($runs === []) {
            return ['state' => 'none', 'url' => null, 'at' => null];
        }

        // GitHub lists newest first; only the runs of that newest commit decide the state.
        $sha = self::text($runs[0], 'head_sha');
        $latest = array_values(array_filter($runs, fn (array $run): bool => self::text($run, 'head_sha') === $sha));
        $state = 'success';
        $url = self::text($runs[0], 'html_url');
        $at = '';
        $silent = 0;
        foreach ($latest as $run) {
            $conclusion = self::optional($run, 'conclusion');
            $completed = self::text($run, 'status') === 'completed';
            if ($completed && in_array($conclusion, ['cancelled', 'stale', 'skipped', 'neutral'], true)) {
                $silent++;
            }
            if (! $completed || $conclusion === 'action_required') {
                $state = $state === 'failure' ? 'failure' : 'pending';
            } elseif (! in_array($conclusion, ['success', 'skipped', 'neutral', 'cancelled', 'stale'], true)) {
                $state = 'failure';
                $url = self::text($run, 'html_url');
            }
            $at = max($at, self::time(self::text($run, 'updated_at')));
        }

        // Runs that did not really run say nothing about the code: show no state rather than green.
        if ($silent === count($latest)) {
            $state = 'none';
        }

        return ['state' => $state, 'url' => $url, 'at' => $at];
    }

    /**
     * The latest published release (no drafts, no pre-releases), or null when there is none.
     *
     * @return array{tag: string, url: string, at: string}|null
     *
     * @throws GithubSyncFailed
     */
    public function latestRelease(?string $token, string $repo): ?array
    {
        try {
            $body = GithubHttp::object($this->http->send('GET', "/repos/{$repo}/releases/latest", $token));
        } catch (GithubSyncFailed $e) {
            if ($e->reason === GithubSyncError::NotFound) {
                return null;
            }
            throw $e;
        }
        $valid = $this->validate($body, [
            'tag_name' => ['required', 'string', 'max:255'],
            'html_url' => ['required', 'string', 'max:500', 'starts_with:https://github.com/'],
            'published_at' => ['required', 'date'],
        ], 'release');

        return ['tag' => self::text($valid, 'tag_name'), 'url' => self::text($valid, 'html_url'), 'at' => self::time(self::text($valid, 'published_at'))];
    }

    /**
     * How many commits $branch is ahead of $tag, or null when GitHub cannot compare them (tag gone).
     *
     * @throws GithubSyncFailed
     */
    public function commitsAhead(string $token, string $repo, string $tag, string $branch): ?int
    {
        $path = "/repos/{$repo}/compare/".rawurlencode($tag).'...'.rawurlencode($branch);
        try {
            $body = GithubHttp::object($this->http->send('GET', $path, $token, ['per_page' => 1]));
        } catch (GithubSyncFailed $e) {
            if ($e->reason === GithubSyncError::NotFound) {
                return null;
            }
            throw $e;
        }
        $ahead = $body['ahead_by'] ?? null;

        return is_int($ahead) && $ahead >= 0 ? $ahead : throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'ahead_by');
    }

    /**
     * @param  array<string, string|int>  $query
     * @return list<array<array-key, mixed>>
     *
     * @throws GithubSyncFailed
     */
    private function list(?string $token, string $path, array $query): array
    {
        $body = $this->http->send('GET', $path, $token, $query)->json();
        if (! is_array($body) || ! array_is_list($body)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'not a list');
        }

        /** @var list<array<array-key, mixed>> */
        return array_values(array_filter($body, is_array(...)));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, list<string>>  $rules
     * @return array<string, mixed>
     *
     * @throws GithubSyncFailed
     */
    private function validate(array $data, array $rules, string $what): array
    {
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, $what.': '.implode(', ', $validator->errors()->keys()));
        }

        /** @var array<string, mixed> */
        return $validator->validated();
    }

    /**
     * A validated, required string field (dotted path).
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $path): string
    {
        $value = data_get($data, $path);

        return is_string($value) ? $value : throw new GithubSyncFailed(GithubSyncError::InvalidResponse, $path);
    }

    /**
     * A validated, optional string field (dotted path).
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function optional(array $data, string $path): ?string
    {
        $value = data_get($data, $path);

        return is_string($value) ? $value : null;
    }

    /** The first line of a commit message or title, trimmed and cut for the screen. */
    private static function firstLine(string $text): string
    {
        $line = trim(strtok($text, "\n") ?: '');

        return mb_substr($line === '' ? '(geen omschrijving)' : $line, 0, 200);
    }

    /** A GitHub time as ISO 8601 in UTC. */
    private static function time(string $value): string
    {
        return CarbonImmutable::parse($value)->utc()->toIso8601ZuluString();
    }
}

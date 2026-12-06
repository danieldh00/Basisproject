<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

/**
 * Reads the issues of one repository from the GitHub REST API (ADR 0017). Read-only, token from config.
 * Every answer is validated before use: GitHub is outside our trust boundary.
 */
final class GithubIssueClient
{
    private const int PER_PAGE = 100;

    /** Enough for a personal repository; a sync never runs away on a huge one. */
    private const int MAX_PAGES = 10;

    /**
     * Issues (not pull requests) changed since $since, or all when null. Open and closed, oldest change first.
     *
     * @throws GithubSyncFailed
     */
    public function issues(string $repo, ?CarbonImmutable $since): GithubIssueBatch
    {
        $token = config()->string('services.github.token');
        if ($token === '') {
            throw new GithubSyncFailed(GithubSyncError::NoToken);
        }

        $issues = [];
        $last = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $query = ['state' => 'all', 'sort' => 'updated', 'direction' => 'asc', 'per_page' => self::PER_PAGE, 'page' => $page];
            if ($since !== null) {
                $query['since'] = $since->utc()->toIso8601ZuluString();
            }
            $items = $this->page($token, $repo, $query);
            foreach ($items as $item) {
                if (! array_key_exists('pull_request', $item)) {
                    $issues[] = $this->issue($item);
                }
            }
            if (count($items) < self::PER_PAGE) {
                return new GithubIssueBatch($issues, true);
            }
            $last = $items[count($items) - 1];
        }

        return new GithubIssueBatch($issues, false, $this->updatedAt($last));
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function updatedAt(array $item): CarbonImmutable
    {
        $updatedAt = $item['updated_at'] ?? null;
        if (! is_string($updatedAt) || Validator::make(['t' => $updatedAt], ['t' => 'date'])->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'updated_at');
        }

        return CarbonImmutable::parse($updatedAt);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return list<array<array-key, mixed>>
     */
    private function page(string $token, string $repo, array $query): array
    {
        try {
            $response = Http::baseUrl(config()->string('services.github.api_url'))
                ->withToken($token)
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)
                ->timeout(15)
                ->get("/repos/{$repo}/issues", $query);
        } catch (ConnectionException $e) {
            throw new GithubSyncFailed(GithubSyncError::Unreachable, $e->getMessage());
        }

        $this->guard($response);
        $body = $response->json();
        if (! is_array($body) || ! array_is_list($body)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'not a list');
        }

        /** @var list<array<array-key, mixed>> */
        return array_values(array_filter($body, is_array(...)));
    }

    private function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        $status = $response->status();
        $rateLimited = $status === 429 || ($status === 403 && ($response->header('x-ratelimit-remaining') === '0' || $response->header('retry-after') !== ''));
        throw new GithubSyncFailed(match (true) {
            $rateLimited => GithubSyncError::RateLimited,
            $status === 401 || $status === 403 => GithubSyncError::Unauthorized,
            $status === 404 || $status === 410 => GithubSyncError::NotFound,
            $status >= 500 => GithubSyncError::Unreachable,
            default => GithubSyncError::InvalidResponse,
        }, "HTTP {$status}");
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function issue(array $item): GithubIssue
    {
        $validator = Validator::make($item, [
            'number' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'title' => ['required', 'string'],
            'state' => ['required', 'in:open,closed'],
            'closed_at' => ['nullable', 'date'],
        ]);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'issue: '.implode(', ', $validator->errors()->keys()));
        }
        /** @var array{number: int, title: string, state: string, closed_at?: string|null} $valid */
        $valid = $validator->validated();
        $closedAt = $valid['state'] === 'closed'
            ? CarbonImmutable::parse($valid['closed_at'] ?? 'now')
            : null;

        $title = mb_substr(trim($valid['title']), 0, 500);

        return new GithubIssue($valid['number'], $title === '' ? "Issue #{$valid['number']}" : $title, $closedAt);
    }
}

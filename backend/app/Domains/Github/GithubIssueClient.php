<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * Reads the issues of one repository from the GitHub REST API (ADR 0017). Read-only; the token comes from the
 * GitHub App installation, or the file fallback (GithubAuth, ADR 0021).
 * Every answer is validated before use: GitHub is outside our trust boundary.
 */
final class GithubIssueClient
{
    /** Who works on a repository (author_association); anybody else, also with an earlier pull request, is an outsider. */
    private const array INSIDERS = ['OWNER', 'MEMBER', 'COLLABORATOR'];

    private const int PER_PAGE = 100;

    /** Enough for a personal repository; a sync never runs away on a huge one. */
    private const int MAX_PAGES = 10;

    public function __construct(private readonly GithubAuth $auth, private readonly GithubHttp $http) {}

    /**
     * Issues (not pull requests) changed since $since, or all when null. Open and closed, oldest change first. After a
     * full page the next request starts at the last change read instead of at the next page number: an issue that
     * changes meanwhile moves to the end and would shift another one onto a page that was read already.
     *
     * @throws GithubSyncFailed
     */
    public function issues(string $repo, ?CarbonImmutable $since): GithubIssueBatch
    {
        $token = $this->auth->token();

        $issues = [];
        $last = null;
        $page = 1;
        for ($request = 1; $request <= self::MAX_PAGES; $request++) {
            $query = ['state' => 'all', 'sort' => 'updated', 'direction' => 'asc', 'per_page' => self::PER_PAGE, 'page' => $page];
            if ($since !== null) {
                $query['since'] = $since->utc()->toIso8601ZuluString();
            }
            $items = $this->page($token, $repo, $query);
            foreach ($items as $item) {
                if (! array_key_exists('pull_request', $item)) {
                    $issue = $this->issue($item);
                    $issues[$issue->number] = $issue;
                }
            }
            if (count($items) < self::PER_PAGE) {
                return new GithubIssueBatch(array_values($issues), true);
            }
            $last = $this->updatedAt($items[count($items) - 1]);
            // A second earlier, so nothing with the same time falls out; more than a page within that second: go on by page number.
            $from = $last->subSecond();
            if ($since === null || $from->greaterThan($since)) {
                $since = $from;
                $page = 1;
            } else {
                $page++;
            }
        }

        return new GithubIssueBatch(array_values($issues), false, $last);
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
        $body = $this->http->send('GET', "/repos/{$repo}/issues", $token, $query)->json();
        if (! is_array($body) || ! array_is_list($body)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'not a list');
        }

        /** @var list<array<array-key, mixed>> */
        return array_values(array_filter($body, is_array(...)));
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
            'author_association' => ['nullable', 'string'],
        ]);
        if ($validator->fails()) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'issue: '.implode(', ', $validator->errors()->keys()));
        }
        /** @var array{number: int, title: string, state: string, closed_at?: string|null, author_association?: string|null} $valid */
        $valid = $validator->validated();
        $closedAt = $valid['state'] === 'closed'
            ? CarbonImmutable::parse($valid['closed_at'] ?? 'now')
            : null;

        $title = mb_substr(trim($valid['title']), 0, 500);

        return new GithubIssue($valid['number'], $title === '' ? "Issue #{$valid['number']}" : $title, $closedAt, ! in_array($valid['author_association'] ?? null, self::INSIDERS, true));
    }
}

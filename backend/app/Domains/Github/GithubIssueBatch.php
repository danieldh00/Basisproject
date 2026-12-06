<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;

/**
 * Result of one fetch. When the page cap was hit, `complete` is false and `resumeFrom` is the update time of the
 * last item read (issues come oldest change first), so the next run continues there instead of skipping the rest.
 */
final readonly class GithubIssueBatch
{
    /**
     * @param  list<GithubIssue>  $issues
     */
    public function __construct(
        public array $issues,
        public bool $complete,
        public ?CarbonImmutable $resumeFrom = null,
    ) {}
}

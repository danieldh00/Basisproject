<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;

/** One issue as the sync needs it; pull requests never get here. */
final readonly class GithubIssue
{
    public function __construct(
        public int $number,
        public string $title,
        public ?CarbonImmutable $closedAt,
    ) {}
}

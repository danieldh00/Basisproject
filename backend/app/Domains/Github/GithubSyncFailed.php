<?php

namespace App\Domains\Github;

use RuntimeException;

final class GithubSyncFailed extends RuntimeException
{
    /** @param  int|null  $status  HTTP status of GitHub's answer, when there was one */
    public function __construct(public readonly GithubSyncError $reason, string $detail = '', public readonly ?int $status = null)
    {
        parent::__construct($reason->value.($detail === '' ? '' : ": {$detail}"));
    }

    /**
     * Whether an optional lookup must still pass this on: a rate limit (the next request fails as well) or a refused
     * permission (403, the part is unavailable). Other failures of an optional lookup just give no result.
     */
    public function stopsRun(): bool
    {
        return $this->reason === GithubSyncError::RateLimited || ($this->reason === GithubSyncError::Unauthorized && $this->status === 403);
    }
}

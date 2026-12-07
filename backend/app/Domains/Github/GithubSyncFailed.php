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
}

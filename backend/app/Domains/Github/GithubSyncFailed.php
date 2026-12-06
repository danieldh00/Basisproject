<?php

namespace App\Domains\Github;

use RuntimeException;

final class GithubSyncFailed extends RuntimeException
{
    public function __construct(public readonly GithubSyncError $reason, string $detail = '')
    {
        parent::__construct($reason->value.($detail === '' ? '' : ": {$detail}"));
    }
}

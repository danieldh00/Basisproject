<?php

namespace App\Domains\Monitor\Client;

use RuntimeException;

/**
 * Why a call to a monitored application failed, as a short code that is stored and shown (ADR 0071). The message is
 * the code itself: nothing of the response, and never a secret, ends up in it.
 */
final class MonitorFailure extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}

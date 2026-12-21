<?php

namespace App\Domains\Monitor\Client;

/**
 * A page of log entries and the cursor to continue from (ADR 0071).
 */
final readonly class LogPage
{
    /** @param  list<LogEntry>  $entries */
    public function __construct(public array $entries, public ?string $cursor) {}
}

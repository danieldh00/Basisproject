<?php

namespace App\Domains\Monitor\Client;

use Carbon\CarbonImmutable;

/**
 * One urgent log entry of a health API, validated and cut to size (ADR 0071).
 */
final readonly class LogEntry
{
    public function __construct(
        public string $id,
        public string $level,
        public CarbonImmutable $time,
        public string $message,
        public string $fingerprint,
        public ?string $context,
    ) {}
}

<?php

namespace App\Domains\Monitor\Client;

/**
 * The outcome of one check: the state it implies and what was seen (ADR 0071).
 */
final readonly class CheckResult
{
    /**
     * @param  'up'|'degraded'|'down'  $state
     * @param  list<array{name: string, status: string, detail: string|null}>|null  $details
     */
    public function __construct(
        public string $state,
        public ?int $status = null,
        public ?int $latencyMs = null,
        public ?string $error = null,
        public ?string $version = null,
        public ?array $details = null,
    ) {}

    public function failed(): bool
    {
        return $this->state === 'down';
    }
}

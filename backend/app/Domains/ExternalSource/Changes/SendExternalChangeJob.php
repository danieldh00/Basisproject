<?php

namespace App\Domains\ExternalSource\Changes;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one change in the queue worker. Never fails as a job: the outcome is stored on the change (ADR 0018), so the
 * owner sees it next to the record and a refused change does not raise the failed-jobs alarm.
 */
final class SendExternalChangeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $changeId) {}

    public function handle(ChangeSender $sender): void
    {
        $sender->send($this->changeId);
    }
}

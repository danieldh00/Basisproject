<?php

namespace App\Domains\ExternalSource\Sync;

use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Syncs one source in the queue worker (the only container with egress and the secrets). One job per source:
 * a slow or failing source never delays another. Unique per source until it starts.
 */
final class SyncExternalSourceJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $sourceId) {}

    public function uniqueId(): string
    {
        return $this->sourceId;
    }

    /**
     * The unique lock ends when the job starts; this keeps a second run of the same source from overlapping a long one.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->sourceId))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    public function handle(SourceSync $sync): void
    {
        $source = ExternalSource::query()->select(ExternalSource::COLUMNS)->find($this->sourceId);
        if ($source !== null && $source->enabled) {
            $sync->sync($source);
        }
    }
}

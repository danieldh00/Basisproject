<?php

namespace App\Domains\ExternalSource;

/** Read-only figures about the external sources for other domains (the start screen). */
final class SourceOverview
{
    public function count(): int
    {
        return ExternalSource::query()->count();
    }
}

<?php

namespace App\Domains\Status;

use Illuminate\Bus\UniqueLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * GET /api/app/version (owner only, Instellingen → Versie, ADR 0044): the installed version, the MCP server version and
 * the latest available one with "update available". Reads the cache only; the queue fills it.
 */
final class VersionController
{
    public function __invoke(): JsonResponse
    {
        $latest = AppVersion::latest();

        return new JsonResponse(['data' => [
            'installed' => AppVersion::installed(),
            'commit' => AppVersion::commit(),
            'channel' => AppVersion::channel(),
            'mcp' => AppVersion::mcp(),
            'latest' => $latest,
            'stack_outdated' => AppVersion::stackOutdated(),
            'update_available' => AppVersion::updateAvailable($latest),
        ]]);
    }

    /** POST /api/app/version/check: queue a check now (the queue worker has the egress); 202, poll GET for the answer. */
    public function check(): JsonResponse
    {
        // A stale uniqueness lock must never make the button do nothing.
        Cache::lock(UniqueLock::getKey(new CheckLatestVersionJob))->forceRelease();
        CheckLatestVersionJob::dispatch();

        return new JsonResponse(['data' => ['queued' => true]], 202);
    }
}

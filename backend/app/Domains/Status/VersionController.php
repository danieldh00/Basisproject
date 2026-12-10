<?php

namespace App\Domains\Status;

use Illuminate\Http\JsonResponse;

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
            'update_available' => AppVersion::updateAvailable($latest),
        ]]);
    }
}

<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\JsonResponse;

/**
 * All sources with their collections, alphabetical. Also feeds the menu, which grows with the number of sources.
 */
final class ListSourcesController
{
    /** A handful in practice; the cap keeps the query bounded. */
    private const int LIMIT = 100;

    public function __invoke(): JsonResponse
    {
        $sources = ExternalSource::query()->select(ExternalSource::COLUMNS)->orderBy('name')->limit(self::LIMIT)->get();

        return new JsonResponse(['data' => SourceResource::collection($sources)]);
    }
}

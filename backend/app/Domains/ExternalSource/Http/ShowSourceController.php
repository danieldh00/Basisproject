<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\JsonResponse;

final class ShowSourceController
{
    public function __invoke(string $source): JsonResponse
    {
        return new JsonResponse(['data' => SourceResource::make(ExternalSource::findForApi($source))]);
    }
}

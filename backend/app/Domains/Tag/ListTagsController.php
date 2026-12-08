<?php

namespace App\Domains\Tag;

use Illuminate\Http\JsonResponse;

/**
 * All tags by name, with how many projects and ideas carry each (for filters and tag management).
 */
final class ListTagsController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => TagResource::all()]);
    }
}

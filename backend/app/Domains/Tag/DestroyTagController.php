<?php

namespace App\Domains\Tag;

use Illuminate\Http\Response;

/**
 * Deletes a tag. Its links cascade (migration 0016); the projects and ideas themselves stay.
 */
final class DestroyTagController
{
    public function __invoke(string $tag): Response
    {
        Tag::query()->select('id')->findOrFail($tag)->delete();

        return response()->noContent();
    }
}

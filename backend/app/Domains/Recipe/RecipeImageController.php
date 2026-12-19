<?php

namespace App\Domains\Recipe;

use Illuminate\Http\Response;

/** The stored photo of a recipe (ADR 0061), served from our own copy, owner only. */
final class RecipeImageController
{
    public function __invoke(string $recipe): Response
    {
        $image = RecipeImage::query()->select(['recipe_id', 'mime', 'content'])->whereKey($recipe)->firstOrFail();
        $bytes = base64_decode($image->content, true);
        abort_if($bytes === false, 404);

        return new Response($bytes, 200, [
            'Content-Type' => $image->mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}

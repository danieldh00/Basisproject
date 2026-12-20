<?php

namespace App\Domains\Recipe;

use Illuminate\Http\Response;

/** The stored photo of a recipe (ADR 0061), served from our own copy, private to its account (ADR 0069). */
final class RecipeImageController
{
    public function __invoke(string $recipe): Response
    {
        // The photo has no owner column: the recipe (scoped to the signed-in account) decides.
        abort_unless(Recipe::query()->whereKey($recipe)->exists(), 404);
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

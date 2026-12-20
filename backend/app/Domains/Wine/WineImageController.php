<?php

namespace App\Domains\Wine;

use Illuminate\Http\Response;

/** The stored bottle photo of a wine (ADR 0067), served from our own copy, private to its account (ADR 0069). */
final class WineImageController
{
    public function __invoke(string $wine): Response
    {
        // The photo has no owner column: the wine (scoped to the signed-in account) decides.
        abort_unless(Wine::query()->whereKey($wine)->exists(), 404);
        $image = WineImage::query()->select(['wine_id', 'mime', 'content'])->whereKey($wine)->firstOrFail();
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

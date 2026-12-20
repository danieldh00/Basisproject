<?php

namespace App\Domains\Wine;

use Illuminate\Http\Response;

/** The stored bottle photo of a wine (ADR 0067), served from our own copy, owner only. */
final class WineImageController
{
    public function __invoke(string $wine): Response
    {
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

<?php

namespace App\Domains\Wine;

use App\Domains\Report\ReportImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Adds or replaces the photo of an existing wine from the app (ADR 0070). The photo is decoded and re-encoded by
 * ReportImage before anything is stored.
 */
final class UploadWinePhotoController
{
    public function __invoke(string $wine, Request $request, WineCatalog $catalog, WineWriter $writer): JsonResponse
    {
        // 8 MB of base64 is the PHP post limit; ReportImage cuts the decoded bytes at 5 MB.
        $request->validate(['image' => ['required', 'string', 'max:7000000']]);
        $found = $catalog->find($wine);
        $image = ReportImage::fromBase64($request->string('image')->toString());
        if (is_string($image)) {
            throw ValidationException::withMessages(['image' => __('wines.'.$image)]);
        }

        return new JsonResponse(['data' => WineResource::one($writer->replacePhoto($found, $image))]);
    }
}

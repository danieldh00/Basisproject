<?php

namespace App\Domains\Wine;

use App\Domains\Report\ReportImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Adds a wine by hand from the app, through the same WineWriter as the MCP tool create-wine. An uploaded photo is decoded
 * and re-encoded by ReportImage before anything is stored.
 */
final class StoreWineController
{
    public function __invoke(StoreWineRequest $request, WineWriter $writer): JsonResponse
    {
        /** @var array<string, mixed> $input */
        $input = $request->validated();
        $image = null;
        if (isset($input['image']) && is_string($input['image'])) {
            $image = ReportImage::fromBase64($input['image']);
            if (is_string($image)) {
                throw ValidationException::withMessages(['image' => __('wines.'.$image)]);
            }
        }
        unset($input['image']);

        return new JsonResponse(['data' => WineResource::one($writer->create($input, $image))], 201);
    }
}

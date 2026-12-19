<?php

namespace App\Domains\Recipe;

use App\Domains\Report\ReportImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Creates a recipe by hand from the app, through the same RecipeWriter as the MCP tool create-recipe. An uploaded photo
 * is decoded and re-encoded by ReportImage before anything is stored.
 */
final class StoreRecipeController
{
    public function __invoke(StoreRecipeRequest $request, RecipeWriter $writer): JsonResponse
    {
        /** @var array<string, mixed> $input */
        $input = $request->validated();
        $image = null;
        if (isset($input['image']) && is_string($input['image'])) {
            $image = ReportImage::fromBase64($input['image']);
            if (is_string($image)) {
                throw ValidationException::withMessages(['image' => __('recipes.'.$image)]);
            }
        }
        unset($input['image']);

        $recipe = $writer->create($input, $image);

        return new JsonResponse(['data' => RecipeResource::detail($recipe)], 201);
    }
}

<?php

namespace App\Domains\Recipe;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and replaces recipes (ADR 0054). Ingredients and steps are replaced as a whole when a list is sent: the
 * list order is the position, so Claude sends the full list and never has to address single lines. A step without
 * `illustration_svg` keeps the drawing of the step at the same position. Ingredients name their step by number, so another
 * number of steps needs the ingredients too (stepsWithoutIngredients()).
 */
final class RecipeWriter
{
    /**
     * @param  array<string, mixed>  $input  validated with RecipeInput::rules(true)
     * @param  array{mime: string, width: int, height: int, size: int, content: string}|null  $upload  a clean photo from ReportImage, instead of `image_url`
     */
    public function create(array $input, ?array $upload = null): Recipe
    {
        return DB::transaction(function () use ($input, $upload): Recipe {
            // An uploaded photo is stored right away under a marker as link; a link is downloaded by the queue worker.
            $marker = 'upload:'.Str::uuid()->toString();
            if ($upload !== null) {
                $input['image_url'] = $marker;
            }
            $recipe = Recipe::query()->create($this->attributes($input));
            $this->replaceLists($recipe, $input);
            if ($upload !== null) {
                RecipeImage::query()->create(['recipe_id' => $recipe->id, 'source_url' => $marker] + $upload);
            } else {
                $this->fetchImage($recipe, $input);
            }

            return Recipe::findDetailed($recipe->id);
        });
    }

    /**
     * @param  array<string, mixed>  $input  validated with RecipeInput::rules(false)
     */
    public function update(Recipe $recipe, array $input): Recipe
    {
        return DB::transaction(function () use ($recipe, $input): Recipe {
            $recipe->fill($this->attributes($input))->save();
            $this->replaceLists($recipe, $input);
            $this->fetchImage($recipe, $input);

            return Recipe::findDetailed($recipe->id);
        });
    }

    /**
     * Whether this update changes the number of steps but leaves the ingredients out, while those name their step: they
     * would end up with the wrong step. Refuse such an update.
     *
     * @param  array<string, mixed>  $input
     */
    public function stepsWithoutIngredients(Recipe $recipe, array $input): bool
    {
        if (! isset($input['steps']) || ! is_array($input['steps']) || isset($input['ingredients'])) {
            return false;
        }

        return count($input['steps']) !== RecipeStep::query()->where('recipe_id', $recipe->id)->count()
            && RecipeIngredient::query()->where('recipe_id', $recipe->id)->whereNotNull('step_position')->exists();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function attributes(array $input): array
    {
        return array_intersect_key($input, array_flip(['appliance', 'title', 'summary', 'heat_source', 'scale_by', 'scale_amount', 'scale_label', 'total_minutes', 'temperature_c', 'notes', 'image_url', 'pairing']))
            + (isset($input['image_url']) ? ['image_error' => null] : []);
    }

    /**
     * A new photo link is downloaded by the queue worker once the recipe is saved (ADR 0061); the old photo stays until then.
     *
     * @param  array<string, mixed>  $input
     */
    private function fetchImage(Recipe $recipe, array $input): void
    {
        if (isset($input['image_url']) && is_string($input['image_url'])) {
            FetchRecipeImageJob::dispatch($recipe->id, $input['image_url'])->afterCommit();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function replaceLists(Recipe $recipe, array $input): void
    {
        if (isset($input['ingredients']) && is_array($input['ingredients'])) {
            RecipeIngredient::query()->where('recipe_id', $recipe->id)->delete();
            foreach (array_values($input['ingredients']) as $position => $line) {
                if (! is_array($line)) {
                    continue;
                }
                $recipe->ingredients()->create([
                    'position' => $position + 1,
                    'name' => $line['name'],
                    'quantity' => $line['quantity'] ?? null,
                    'unit' => $line['unit'] ?? null,
                    'scales' => $line['scales'] ?? true,
                    'note' => $line['note'] ?? null,
                    'step_position' => $line['step'] ?? null,
                ]);
            }
        }
        if (isset($input['steps']) && is_array($input['steps'])) {
            // A step sent without `illustration_svg` keeps the drawing it had at that position; only an empty string or null clears it.
            /** @var array<int, string|null> $drawings */
            $drawings = RecipeStep::query()->where('recipe_id', $recipe->id)->pluck('illustration_svg', 'position')->all();
            RecipeStep::query()->where('recipe_id', $recipe->id)->delete();
            foreach (array_values($input['steps']) as $position => $step) {
                if (! is_array($step)) {
                    continue;
                }
                $svg = array_key_exists('illustration_svg', $step)
                    ? (is_string($step['illustration_svg']) ? SvgSanitizer::clean($step['illustration_svg']) : null)
                    : ($drawings[$position + 1] ?? null);
                $recipe->steps()->create([
                    'position' => $position + 1,
                    'body' => $step['body'],
                    'timer_seconds' => $step['timer_seconds'] ?? null,
                    'timer_scales' => $step['timer_scales'] ?? false,
                    'heat_level' => $step['heat_level'] ?? null,
                    'temperature_c' => $step['temperature_c'] ?? null,
                    'done_when' => $step['done_when'] ?? null,
                    'illustration_svg' => $svg,
                ]);
            }
        }
    }
}

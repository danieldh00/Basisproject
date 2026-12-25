<?php

namespace App\Domains\Mcp\Tools\Recipes;

use App\Domains\Recipe\Appliance;
use App\Domains\Recipe\HeatSource;
use App\Domains\Recipe\RecipePairing;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The tool arguments for writing a recipe, shared by create-recipe and update-recipe (ADR 0054).
 */
final class RecipeToolSupport
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema, bool $create): array
    {
        $title = $schema->string()->max(200)->description('Recipe title');
        $image = $schema->string()->max(1000)->description('REQUIRED for a new recipe: https link to a real photo of this dish from the internet (a direct link to a jpg, png or webp, ideally at least 800 px wide, from a recipe site or Wikimedia Commons). The server downloads it in the background; get-recipe shows image.status (pending, ready or failed with an error). On update: a new link replaces the photo.');
        $appliance = $schema->string()->enum(Appliance::values())->description('Cooking device: kamado, instant_pot_pro, le_creuset, stainless_pan or sauce (sauces are a group of their own)');

        return [
            'appliance' => $create ? $appliance->required() : $appliance,
            'title' => $create ? $title->required() : $title,
            'summary' => $schema->string()->max(2000)->description('One or two sentences about the dish'),
            'heat_source' => $schema->string()->enum(HeatSource::values())->description('Pan recipes: ceramic (ceramic hob, levels 1 to 9), induction, gas, electric or oven'),
            'scale_by' => $schema->string()->enum(['servings', 'weight'])->description('What the quantities scale on: servings (default) or weight of the main ingredient (meat, fish)'),
            'scale_amount' => $schema->integer()->min(1)->description('The amount the ingredient quantities are written for: servings, or grams of the main ingredient when scale_by is weight'),
            'scale_label' => $schema->string()->max(100)->description('Name of the main ingredient when scale_by is weight, e.g. "Pork shoulder"'),
            'total_minutes' => $schema->integer()->min(1)->description('Total time in minutes'),
            'temperature_c' => $schema->integer()->min(0)->description('Main temperature in °C (kamado, oven)'),
            'notes' => $schema->string()->max(5000)->description('Tips and notes'),
            'pairing' => $schema->object([
                'richness' => $schema->integer()->min(1)->max(5)->description('How rich or heavy the dish is: 1 light (salad, steamed fish) to 5 heavy (braised meat, cream sauce)')->required(),
                'acidity' => $schema->integer()->min(1)->max(5)->description('How acidic the dish is (tomato, lemon, vinegar): 1 none to 5 very')->required(),
                'spice' => $schema->integer()->min(0)->max(5)->description('How spicy hot: 0 none to 5 very'),
                'sweetness' => $schema->integer()->min(0)->max(5)->description('How sweet the dish is: 0 none to 5 dessert'),
                'protein' => $schema->string()->enum(RecipePairing::PROTEINS)->description('The main kind of food')->required(),
                'hint' => $schema->string()->max(300)->description('One sentence in the language of the user on which wine fits, for example "Fris en droog, geen hout"'),
            ])->description('What this dish asks of a wine (ADR 0066), for the wine-with-meal match. Set it on every recipe; update-recipe can add it later. Send null to remove it.'),
            'image_url' => $create ? $image->required() : $image,
            'ingredients' => self::ingredients($schema, $create),
            'steps' => self::steps($schema, $create),
        ];
    }

    private static function ingredients(JsonSchema $schema, bool $create): Type
    {
        $list = $schema->array()->description('All ingredient lines in order. On update the whole list is replaced.')->items($schema->object([
            'name' => $schema->string()->max(200)->required(),
            'quantity' => $schema->number()->min(0)->description('Amount for scale_amount; leave out for "to taste"'),
            'unit' => $schema->string()->max(20)->description('g, kg, ml, l, el, tl, stuks, ...'),
            'scales' => $schema->boolean()->description('false for lines that do not grow with the amount (charcoal, a splash of vinegar); default true'),
            'note' => $schema->string()->max(200),
            'step' => $schema->integer()->min(1)->max(100)->description('Number of the step (1 = first) this line is used in; the cook view shows it with that step. Leave out for a line that belongs to no particular step.'),
        ]));

        return $create ? $list->required() : $list;
    }

    private static function steps(JsonSchema $schema, bool $create): Type
    {
        $list = $schema->array()->description('All steps in order. On update the whole list is replaced. The cook view shows one step at a time, with the next step as a preview.')->items($schema->object([
            'body' => $schema->string()->max(3000)->description('What to do, in the language of the user')->required(),
            'timer_seconds' => $schema->integer()->min(1)->description('Timer for this step'),
            'timer_scales' => $schema->boolean()->description('true when the time grows with the amount (roasting a bigger piece of meat); default false'),
            'heat_level' => $schema->integer()->min(1)->max(9)->description('Hob level 1 to 9 for pan recipes'),
            'temperature_c' => $schema->integer()->min(0)->description('Temperature in °C for this step'),
            'done_when' => $schema->string()->max(300)->description('How to see that the step is done'),
            'illustration_svg' => $schema->string()->max(30000)->description('Usually leave this out: the app picks a fitting picture of its own from the words of the step and shows your drawing only when none fits. A plain SVG with viewBox="0 0 300 150" and a warm background (#fff7ed). Only shapes (path, circle, ellipse, rect, line, polygon, text, g, gradients); no scripts, links, images or style. Draw the device, the food and, where it matters, the heat or smoke. On update: leave it out to keep the current drawing of this position, an empty string to remove it.'),
        ]));

        return $create ? $list->required() : $list;
    }
}

<?php

namespace App\Domains\Mcp\Tools\Recipes;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpRoles;
use App\Domains\Recipe\RecipeInput;
use App\Domains\Recipe\RecipeResource;
use App\Domains\Recipe\RecipeWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('create-recipe')]
#[Description('Adds a recipe to the recipe tracker: one cooking device (kamado, instant_pot_pro, le_creuset, stainless_pan) or a sauce, with ingredients and steps. Quantities are written for scale_amount (servings, or grams of the main ingredient) and the app scales them. A photo of the dish is mandatory: find a real one on the internet and pass its https link as image_url. Give every step a timer, heat level or temperature where it applies and a "done_when" cue; the app adds a picture to each step itself. Read the skill recept-maken first (get-skill if your client does not load skills). Write titles, ingredients and steps in the language of the user (usually Dutch).')]
final class CreateRecipeTool extends Tool
{
    /** Owner only: recipes are personal. */
    public function shouldRegister(): bool
    {
        return McpRoles::cook();
    }

    public function handle(Request $request, RecipeWriter $writer, McpAudit $audit): Response
    {
        /** @var array<string, mixed> $input */
        $input = $request->validate(RecipeInput::rules(true));
        $recipe = $writer->create($input);
        $audit->record($request, 'recipe_created', ['recipe' => $recipe->id]);

        return Response::json(['recipe' => RecipeResource::detail($recipe)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return RecipeToolSupport::schema($schema, true);
    }
}

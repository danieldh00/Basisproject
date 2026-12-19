<?php

namespace App\Domains\Mcp\Tools\Recipes;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeInput;
use App\Domains\Recipe\RecipeResource;
use App\Domains\Recipe\RecipeWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(true)]
#[Name('update-recipe')]
#[Description('Changes a recipe. Send only the fields that change; when you send ingredients or steps, the whole list is replaced, so send the full list, a step sent without illustration_svg keeps the drawing of the step at the same position (send an empty string to remove it; send a new SVG to replace it; if you insert or delete a step, resend the drawings so they stay with the right step). Get the current recipe with get-recipe first.')]
final class UpdateRecipeTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, RecipeWriter $writer, McpAudit $audit): Response
    {
        /** @var array<string, mixed> $input */
        $input = $request->validate(['recipe_id' => ['required', 'uuid'], ...RecipeInput::rules(false)]);
        try {
            $recipe = Recipe::queryForApi()->whereNull('archived_at')->findOrFail(McpInput::string($input, 'recipe_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Recipe not found. Use list-recipes to see the ids.');
        }
        unset($input['recipe_id']);
        $updated = $writer->update($recipe, $input);
        $audit->record($request, 'recipe_updated', ['recipe' => $updated->id]);

        return Response::json(['recipe' => RecipeResource::detail($updated)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['recipe_id' => $schema->string()->description('Recipe id from list-recipes')->required()] + RecipeToolSupport::schema($schema, false);
    }
}

<?php

namespace App\Domains\Mcp\Tools\Recipes;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-recipe')]
#[Description('One recipe with all ingredients and steps (the drawings themselves are left out; has_illustration says whether a step has one).')]
final class GetRecipeTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request): Response
    {
        $input = $request->validate(['recipe_id' => ['required', 'uuid']]);
        try {
            $recipe = Recipe::findDetailed(McpInput::string($input, 'recipe_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Recipe not found. Use list-recipes to see the ids.');
        }

        return Response::json(['recipe' => RecipeResource::detail($recipe, false)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['recipe_id' => $schema->string()->description('Recipe id from list-recipes')->required()];
    }
}

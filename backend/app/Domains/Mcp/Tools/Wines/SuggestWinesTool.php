<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\PairingFinder;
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
#[Name('suggest-wines')]
#[Description('The wines in stock that fit a recipe, best first, with a score from 0 to 100 and the traits that fit or clash. "skipped" counts wines without taste profile (fill them with update-wine) or a recipe without pairing (set it with update-recipe).')]
final class SuggestWinesTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, PairingFinder $finder): Response
    {
        $input = $request->validate(['recipe_id' => ['required', 'uuid']]);
        try {
            $result = $finder->winesFor(McpInput::string($input, 'recipe_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Recipe not found. Use list-recipes to see the ids.');
        }

        return Response::json($result);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['recipe_id' => $schema->string()->description('Recipe id from list-recipes')->required()];
    }
}

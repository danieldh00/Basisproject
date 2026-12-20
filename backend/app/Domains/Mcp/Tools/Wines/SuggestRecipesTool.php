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
#[Name('suggest-recipes')]
#[Description('The recipes that fit a wine, best first, with a score from 0 to 100 and the traits that fit or clash. "skipped" counts recipes without pairing profile (set it with update-recipe) or a wine without taste profile.')]
final class SuggestRecipesTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, PairingFinder $finder): Response
    {
        $input = $request->validate(['wine_id' => ['required', 'uuid']]);
        try {
            $result = $finder->recipesFor(McpInput::string($input, 'wine_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Wine not found. Use list-wines to see the ids.');
        }

        return Response::json($result);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['wine_id' => $schema->string()->description('Wine id from list-wines')->required()];
    }
}

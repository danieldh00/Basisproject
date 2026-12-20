<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\WineCatalog;
use App\Domains\Wine\WineResource;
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
#[Name('get-wine')]
#[Description('One wine with all its fields.')]
final class GetWineTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, WineCatalog $catalog): Response
    {
        $input = $request->validate(['wine_id' => ['required', 'uuid']]);
        try {
            $wine = $catalog->find(McpInput::string($input, 'wine_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Wine not found. Use list-wines to see the ids.');
        }

        return Response::json(['wine' => WineResource::one($wine)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['wine_id' => $schema->string()->description('Wine id from list-wines')->required()];
    }
}

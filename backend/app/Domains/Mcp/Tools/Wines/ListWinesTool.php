<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\WineCatalog;
use App\Domains\Wine\WineKind;
use App\Domains\Wine\WineResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('list-wines')]
#[Description('Wines in the cellar with their taste profile and the verdict of the owner. Check this before adding a wine, so you do not add one twice (same name, producer and vintage: use update-wine and raise bottles).')]
final class ListWinesTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, WineCatalog $catalog): Response
    {
        $input = $request->validate(['kind' => ['sometimes', 'nullable', Rule::enum(WineKind::class)], 'in_stock' => ['sometimes', 'boolean']]);
        $kind = WineKind::tryFrom(is_string($input['kind'] ?? null) ? $input['kind'] : '');

        return Response::json(['wines' => WineResource::collection($catalog->list($kind, ($input['in_stock'] ?? false) === true))]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(WineKind::values())->description('Only this kind of wine'),
            'in_stock' => $schema->boolean()->description('Only wines with at least one bottle left'),
        ];
    }
}

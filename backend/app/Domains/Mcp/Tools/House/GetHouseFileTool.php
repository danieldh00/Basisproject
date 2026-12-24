<?php

namespace App\Domains\Mcp\Tools\House;

use App\Domains\House\HouseFile;
use App\Domains\House\HousePath;
use App\Domains\House\HousePlacing;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-house-file')]
#[Description('The private house file behind the live 3D house (/huis): levels with walls, rooms, furniture and spots, the roof and the garden, in metres. Without path the whole file (large); with path one part, such as "levels.0.rooms" or "roof". The path "layout" gives what the owner moved in the edit mode instead: one entry per device, power stream or piece of furniture (piece-…). Private data of the owner: never copy it into a repository, pull request or document.')]
final class GetHouseFileTool extends Tool
{
    /** Owner only: the layout of the house is private (ADR 0078, ADR 0081). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, HouseFile $file): Response
    {
        $input = $request->validate(['path' => ['sometimes', 'nullable', 'string', 'max:200']]);
        $house = $file->current();
        if ($house === null) {
            return Response::error(__('mcp.house_missing'));
        }
        $path = McpInput::string($input, 'path') ?? '';
        if ($path === 'layout') {
            return Response::json(['path' => $path, 'value' => (object) HousePlacing::layout()]);
        }
        $part = $path === '' ? ['found' => true, 'value' => $house->content] : HousePath::read($house->content, $path);
        if (! $part['found']) {
            return Response::error(__('mcp.house_path', ['path' => $path]));
        }

        return Response::json([
            'saved_at' => $house->created_at?->utc()->toIso8601ZuluString(),
            'path' => $path,
            'value' => $part['value'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->max(200)->description('Part to read: keys and list positions (from 0) with dots, such as "levels.1.rooms.0". Leave out for the whole file.'),
        ];
    }
}

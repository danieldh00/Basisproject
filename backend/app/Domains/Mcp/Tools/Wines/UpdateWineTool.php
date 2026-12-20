<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\WineCatalog;
use App\Domains\Wine\WineInput;
use App\Domains\Wine\WineResource;
use App\Domains\Wine\WineWriter;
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
#[Name('update-wine')]
#[Description('Changes a wine. Send only the fields that change; a list (grapes, aromas, sources, estimated) is replaced as a whole. Use it to fill in or correct the taste profile, to change the number of bottles and to add a wine that was drunk in the past to the cellar with bottles 0 so it counts for the taste profile.')]
final class UpdateWineTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, WineWriter $writer, WineCatalog $catalog, McpAudit $audit): Response
    {
        /** @var array<string, mixed> $input */
        $input = $request->validate(['wine_id' => ['required', 'uuid'], ...WineInput::rules(false)]);
        try {
            $wine = $catalog->find(McpInput::string($input, 'wine_id') ?? '');
        } catch (ModelNotFoundException) {
            return Response::error('Wine not found. Use list-wines to see the ids.');
        }
        unset($input['wine_id']);
        $updated = $writer->update($wine, $input);
        $audit->record($request, 'wine_updated', ['wine' => $updated->id]);

        return Response::json(['wine' => WineResource::one($updated)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['wine_id' => $schema->string()->description('Wine id from list-wines')->required()] + WineToolSupport::schema($schema, false);
    }
}

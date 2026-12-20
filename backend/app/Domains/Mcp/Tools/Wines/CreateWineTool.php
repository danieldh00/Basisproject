<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpRoles;
use App\Domains\Wine\WineInput;
use App\Domains\Wine\WineResource;
use App\Domains\Wine\WineWriter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('create-wine')]
#[Description('Adds a wine to the cellar, from a photo of the label or from a list such as a Vivino cellar.csv export. Look the wine up on the internet and fill producer, grapes, region, drink window, price, aromas and the six taste traits (body, acidity, tannin, sweetness, oak, fruit, 1 to 5), with the source links; list what you estimated in "estimated". Read the skill wijn-toevoegen first (get-skill if your client does not load skills). Check list-wines first. Write texts in the language of the user (usually Dutch).')]
final class CreateWineTool extends Tool
{
    /** Owner only: the cellar and the taste profile are personal. */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, WineWriter $writer, McpAudit $audit): Response
    {
        /** @var array<string, mixed> $input */
        $input = $request->validate(WineInput::rules(true));
        $wine = $writer->create($input);
        $audit->record($request, 'wine_created', ['wine' => $wine->id]);

        return Response::json(['wine' => WineResource::one($wine)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return WineToolSupport::schema($schema, true);
    }
}

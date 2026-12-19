<?php

namespace App\Domains\Mcp\Tools\Recipes;

use App\Domains\Mcp\McpRoles;
use App\Domains\Recipe\Appliance;
use App\Domains\Recipe\RecipeCatalog;
use App\Domains\Recipe\RecipeResource;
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
#[Name('list-recipes')]
#[Description('Recipes in the recipe tracker (without ingredients and steps), optionally for one cooking device. Check this before adding a recipe, so you do not add one twice.')]
final class ListRecipesTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, RecipeCatalog $catalog): Response
    {
        $input = $request->validate(['appliance' => ['sometimes', 'nullable', Rule::enum(Appliance::class)]]);
        $appliance = Appliance::tryFrom(is_string($input['appliance'] ?? null) ? $input['appliance'] : '');

        return Response::json(['recipes' => RecipeResource::collection($catalog->list($appliance))]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['appliance' => $schema->string()->enum(Appliance::values())->description('Only recipes for this device')];
    }
}

<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Idea\IdeaCapture;
use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('create-idea')]
#[Description('Legt een nieuw idee vast (status nieuw). Omzetten naar een project gaat via het dashboard.')]
final class CreateIdeaTool extends Tool
{
    public function handle(Request $request, IdeaCapture $ideas, McpAudit $audit): Response
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);
        $description = McpInput::string($input, 'description');
        $description = $description === '' ? null : $description;

        $idea = $ideas->create(McpInput::string($input, 'title') ?? '', $description);
        $audit->record($request, 'idea_created', ['idea' => $idea['id']]);

        return Response::json(['idea' => $idea]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(200)->description('Korte titel')->required(),
            'description' => $schema->string()->max(10000)->description('Toelichting (optioneel)'),
        ];
    }
}

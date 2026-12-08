<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Idea\IdeaCapture;
use App\Domains\Idea\IdeaStatus;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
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
#[Name('list-ideas')]
#[Description('Lijst van niet-gearchiveerde ideeën, nieuwste eerst. Zonder status alle open ideeën (omgezette niet).')]
final class ListIdeasTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, IdeaCapture $ideas): Response
    {
        $input = $request->validate(['status' => ['sometimes', 'nullable', Rule::enum(IdeaStatus::class)]]);
        $status = IdeaStatus::tryFrom(McpInput::string($input, 'status') ?? '');

        return Response::json(['ideas' => $ideas->list($status)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_column(IdeaStatus::cases(), 'value'))
                ->description('new = nieuw, exploring = uitwerken, parked = geparkeerd, converted = omgezet naar project'),
        ];
    }
}

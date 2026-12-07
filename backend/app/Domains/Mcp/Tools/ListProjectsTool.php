<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectStatus;
use App\Domains\Project\ProjectWork;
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
#[Name('list-projects')]
#[Description('Lijst van niet-gearchiveerde projecten (hoogste prioriteit eerst), met status, voortgang en aantal taken. Optioneel één status.')]
final class ListProjectsTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work): Response
    {
        $input = $request->validate(['status' => ['sometimes', 'nullable', Rule::enum(ProjectStatus::class)]]);
        $status = ProjectStatus::tryFrom(McpInput::string($input, 'status') ?? '');

        return Response::json(['projects' => $work->list($status)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('planned = gepland, active = actief, on_hold = gepauzeerd, done = afgerond'),
        ];
    }
}

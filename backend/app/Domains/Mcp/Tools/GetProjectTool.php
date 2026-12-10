<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-project')]
#[Description('Eén project met beschrijving, voortgang en de secties (id, naam) en alle taken (id, sectie-id, titel, status, afgerond, GitHub-issuenummer). Project op naam, code (PRJ-0003) of id.')]
final class GetProjectTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work): Response
    {
        $input = $request->validate(['project' => ['required', 'string', 'max:64']]);
        $project = $work->find(McpInput::string($input, 'project') ?? '');

        return $project === null ? Response::error(__('mcp.project_not_found')) : Response::json(['project' => $project]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam (bijvoorbeeld "AquaTech"), projectcode (PRJ-0003) of id')->required(),
        ];
    }
}

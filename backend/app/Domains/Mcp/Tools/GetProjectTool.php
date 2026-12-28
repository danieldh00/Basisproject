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
#[Description('One project with description, progress, sections (id, name) and all tasks (id, section id, title, description (truncated; get-task gives the full text), status, done, GitHub issue number). Project by name, code (PRJ-0003) or id.')]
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
            'project' => $schema->string()->description('Project name (e.g. "AquaTech"), project code (PRJ-0003) or id')->required(),
        ];
    }
}

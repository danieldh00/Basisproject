<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('add-task')]
#[Description('Voegt een taak toe aan het eind van de takenlijst van een project.')]
final class AddTaskTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:500'],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '');
        if ($projectId === null) {
            return Response::error(__('mcp.project_not_found'));
        }

        $task = $work->addTask($projectId, McpInput::string($input, 'title') ?? '');
        $audit->record($request, 'task_added', ['project' => $projectId, 'task' => $task['id']]);

        return Response::json(['project' => $work->label($projectId), 'task' => $task]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam (bijvoorbeeld "AquaTech"), projectcode (PRJ-0003) of id')->required(),
            'title' => $schema->string()->max(500)->description('Korte, concrete taak')->required(),
        ];
    }
}

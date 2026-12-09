<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Name('set-task-done')]
#[Description('Vinkt een taak af (done=true) of zet hem weer open (done=false). Taken met een GitHub-issuenummer kunnen alleen op GitHub.')]
final class SetTaskDoneTool extends Tool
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
            'task' => ['required', 'uuid'],
            'done' => ['required', 'boolean:strict'],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '');
        if ($projectId === null) {
            return Response::error(__('mcp.project_not_found'));
        }

        try {
            $task = $work->setTaskDone($projectId, strtolower(McpInput::string($input, 'task') ?? ''), $input['done'] === true);
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.task_not_found'));
        }
        $audit->record($request, 'task_done_set', ['project' => $projectId, 'task' => $task['id'], 'done' => $input['done'] === true]);

        return Response::json(['task' => $task]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam (bijvoorbeeld "AquaTech"), projectcode (PRJ-0003) of id')->required(),
            'task' => $schema->string()->format('uuid')->description('Id van de taak (uit get-project)')->required(),
            'done' => $schema->boolean()->description('true = afgerond, false = weer open')->required(),
        ];
    }
}

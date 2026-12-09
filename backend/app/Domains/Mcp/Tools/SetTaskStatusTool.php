<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use App\Domains\Project\TaskStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Moves an existing task to another column of the project's board (ADR 0031, 0033). Report cards follow their report
 * and GitHub tasks their issue; those refusals come back as a readable error.
 */
#[IsIdempotent]
#[Name('set-task-status')]
#[Description('Zet de status van een bestaande taak op het takenbord: todo (te doen), doing (bezig), waiting (wacht) of done (afgerond). Een taak van een melding (TAK-…) volgt de melding: zet daar de status met set-request-status. Een GitHub-taak kan alleen tussen todo, doing en waiting.')]
final class SetTaskStatusTool extends Tool
{
    /** Owner only, like set-task-done: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'task' => ['required', 'uuid'],
            'status' => ['required', 'string', Rule::enum(TaskStatus::class)],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '');
        if ($projectId === null) {
            return Response::error(__('mcp.project_not_found'));
        }
        $status = TaskStatus::from(McpInput::string($input, 'status') ?? '');

        try {
            $task = $work->setTaskStatus($projectId, strtolower(McpInput::string($input, 'task') ?? ''), $status);
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.task_not_found'));
        }
        $audit->record($request, 'task_status_set', ['project' => $projectId, 'task' => $task['id'], 'status' => $status->value]);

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
            'status' => $schema->string()->enum(array_map(static fn (TaskStatus $status): string => $status->value, TaskStatus::cases()))
                ->description('todo, doing, waiting of done')->required(),
        ];
    }
}

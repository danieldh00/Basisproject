<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\Tools\Tasks\TaskToolSupport;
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
 * and GitHub tasks their issue; those refusals come back as a readable error. Builders may use it on the projects they
 * work on (ADR 0037).
 */
#[IsIdempotent]
#[Name('set-task-status')]
#[Description('Sets the status of an existing task on the board: todo, doing, waiting or done. A task filed by a reporter (code TAK-…) follows its conversation: set its status with set-request-status. waiting notifies nobody: for a question use set-request-status with question, on every task. A GitHub task can only move between todo, doing and waiting.')]
final class SetTaskStatusTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0037); a builder only on its own projects. */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'task' => ['required', 'uuid'],
            'status' => ['required', 'string', Rule::enum(TaskStatus::class)],
        ]);
        $projectId = $this->projectFrom($request, McpInput::string($input, 'project') ?? '');
        if ($projectId instanceof Response) {
            return $projectId;
        }
        $status = TaskStatus::from(McpInput::string($input, 'status') ?? '');

        try {
            $task = $work->setTaskStatus($projectId, self::taskId($input), $status);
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
            'project' => $schema->string()->description('Project name (e.g. "AquaTech"), project code (PRJ-0003) or id')->required(),
            'task' => $schema->string()->format('uuid')->description('Task id (from list-tasks or get-project)')->required(),
            'status' => $schema->string()->enum(array_map(static fn (TaskStatus $status): string => $status->value, TaskStatus::cases()))
                ->description('todo, doing, waiting or done')->required(),
        ];
    }
}

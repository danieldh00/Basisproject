<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\TaskQueries;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * One task with its full description, linked PR and conversation (ADR 0037).
 */
#[IsReadOnly]
#[Name('get-task')]
#[Description('Eén taak met de volledige toelichting, sectie, status, gekoppelde PR en de reacties (oudste eerst). Lees dit vóór je aan een taak begint en opnieuw als hij op "wacht" stond: het antwoord van de eigenaar staat in de reacties.')]
final class GetTaskTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, TaskQueries $queries): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'task' => ['required', 'uuid'],
        ]);
        $projectId = $this->projectFrom($request, McpInput::string($input, 'project') ?? '');
        if ($projectId instanceof Response) {
            return $projectId;
        }

        try {
            return Response::json(['task' => $queries->find($projectId, self::taskId($input))]);
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.task_not_found'));
        }
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam ("AquaTech"), projectcode (PRJ-0003) of id')->required(),
            'task' => $schema->string()->format('uuid')->description('Id van de taak (uit list-tasks)')->required(),
        ];
    }
}

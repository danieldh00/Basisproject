<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\Tools\Reports\LinkPrTool;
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

/**
 * Links the pull request that builds a task (ADR 0037); the card shows it and an open task moves to "bezig".
 */
#[IsIdempotent(true)]
#[Name('link-task-pr')]
#[Description('Koppelt een pull request aan een taak (nummer of GitHub-link). De PR staat daarna op het kaartje en een open taak gaat naar doing (bezig). Zet de taak op done met set-task-status zodra de PR gemerged is. Voor een melding (TAK-…) gebruik je link-pr.')]
final class LinkTaskPrTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'task' => ['required', 'uuid'],
            'pr' => ['required', 'string', 'max:300'],
        ]);
        $projectId = $this->projectFrom($request, McpInput::string($input, 'project') ?? '');
        if ($projectId instanceof Response) {
            return $projectId;
        }
        $pr = LinkPrTool::parsePr(McpInput::string($input, 'pr') ?? '');
        if ($pr === null) {
            return Response::error((string) __('reports.pr_invalid'));
        }

        try {
            $task = $work->linkTaskPr($projectId, self::taskId($input), $pr['number'], $pr['url']);
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.task_not_found'));
        }
        $audit->record($request, 'task_pr_linked', ['project' => $projectId, 'task' => $task['id'], 'pr' => $pr['number']]);

        return Response::json(['task' => $task]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam ("AquaTech"), projectcode (PRJ-0003) of id')->required(),
            'task' => $schema->string()->format('uuid')->description('Id van de taak (uit list-tasks)')->required(),
            'pr' => $schema->string()->description('PR-nummer (123) of link (https://github.com/eigenaar/repo/pull/123)')->required(),
        ];
    }
}

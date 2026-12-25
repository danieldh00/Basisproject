<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\Tools\Reports\LinkPrTool;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Links the pull request that builds a task (ADR 0037). Alias of link-pr (ADR 0057): the task becomes "PR open".
 */
#[IsIdempotent(true)]
#[Name('link-task-pr')]
#[Description('Links a pull request to a task (number or GitHub link). The PR then shows on the card and the task moves to "PR open". Same as link-pr. Set the task to done once the PR is merged; in a project with a test environment set testing first (set-request-status).')]
final class LinkTaskPrTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, Reports $reports, McpAudit $audit): Response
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

        $report = $this->taskAsReport($request, $projectId, self::taskId($input));
        if ($report === null) {
            return Response::error(__('mcp.task_not_found'));
        }
        try {
            $report = $reports->linkPr($this->actor($request), $report, $pr['number'], $pr['url']);
        } catch (ReportException $exception) {
            return Response::error($exception->text());
        }
        $audit->record($request, 'task_pr_linked', ['project' => $projectId, 'task' => $report->id, 'pr' => $pr['number']]);

        return Response::json(['request' => $report->code, 'task' => $report->id, 'status' => $report->status->value, 'pr' => $pr['number']]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project name ("AquaTech"), project code (PRJ-0003) or id')->required(),
            'task' => $schema->string()->format('uuid')->description('Task id (from list-tasks)')->required(),
            'pr' => $schema->string()->description('PR number (123) or link (https://github.com/owner/repo/pull/123)')->required(),
        ];
    }
}

<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Report\ReportComment;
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
 * Adds a line to a task's conversation (ADR 0037). Alias of comment-request: a task and a request are one thing and
 * share the conversation (ADR 0057).
 */
#[IsIdempotent(false)]
#[Name('comment-task')]
#[Description('Posts a comment on a task: a question for the owner, progress or an explanation. If you ask a question, then set the task to question with set-request-status (request = the TAK code): the owner gets a notification and the answer puts the task back to accepted. set-task-status waiting notifies nobody. Write @name to notify someone by push and mail; the names are under "people" in get-request. Same as comment-request (a task and a request are the same thing, code TAK-…).')]
final class CommentTaskTool extends Tool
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
            'text' => ['required', 'string', 'max:'.ReportComment::MAX_LENGTH],
        ]);
        $projectId = $this->projectFrom($request, McpInput::string($input, 'project') ?? '');
        if ($projectId instanceof Response) {
            return $projectId;
        }
        $text = McpInput::string($input, 'text') ?? ''; // trimmed; `required` already refuses blank text

        $report = $this->taskAsReport($request, $projectId, self::taskId($input));
        if ($report === null) {
            return Response::error(__('mcp.task_not_found'));
        }
        try {
            $report = $reports->comment($this->actor($request), $report, $text, 'mcp');
        } catch (ReportException $exception) {
            return Response::error($exception->text());
        }
        $audit->record($request, 'task_commented', ['project' => $projectId, 'task' => $report->id]);

        return Response::json(['request' => $report->code, 'task' => $report->id, 'status' => $report->status->value]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project name ("AquaTech"), project code (PRJ-0003) or id')->required(),
            'task' => $schema->string()->format('uuid')->description('Task id (from list-tasks)')->required(),
            'text' => $schema->string()->max(ReportComment::MAX_LENGTH)->description('The comment, in plain language')->required(),
        ];
    }
}

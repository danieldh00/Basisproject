<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('set-request-status')]
#[Description('Sets the status of a request: "question", "building" (from accepted or question; "already taken" = skip it), "pr_open" (after link-pr), "testing" (from building or pr_open, after the merge to the test environment; test_instructions required, test_url recommended; calling it again replaces them and drops an earlier approval), "done" (version required) or "rejected" (reason required). This tool never approves a test: people do that in the dashboard, and approve-request does it for what you tested yourself, where the owner allows it. Back to "accepted" only from "building", "pr_open" or "testing" (for example PR closed without merge), with a reason; it goes into the conversation.')]
final class SetRequestStatusTool extends Tool
{
    use ReportToolSupport;

    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, Reports $reports, McpAudit $audit): Response
    {
        $input = $request->validate([
            'request' => ['required', 'string', 'max:64'],
            'status' => ['required', 'string', 'max:20'],
            'version' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'test_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'test_instructions' => ['nullable', 'string', 'max:2000'],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $status = ReportStatus::parse(McpInput::string($input, 'status') ?? '');
        if ($status === null) {
            return Response::error((string) __('reports.status_unknown', ['statuses' => implode(', ', ReportStatus::values())]));
        }

        // Read before the locked change: with two calls at the same moment the audit "from" can be one step behind;
        // the status lines in the conversation come from the locked row and are always exact.
        $from = $report->status;
        try {
            $report = $reports->setStatus($this->actor($request), $report, $status, McpInput::string($input, 'version'), McpInput::string($input, 'reason'), [
                'instructions' => McpInput::string($input, 'test_instructions'),
                'url' => McpInput::string($input, 'test_url'),
            ]);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_status_changed', ['report' => $report->id, 'from' => $from->value, 'to' => $report->status->value]);

        return Response::json(['request' => $report->code, 'status' => $report->status->value]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Request code (TAK-0012)')->required(),
            'status' => $schema->string()->description('New status: question, building, pr_open, testing, done, rejected, or accepted (only reset from building, pr_open or testing)')->required(),
            'test_instructions' => $schema->string()->max(2000)->description('Required for testing: what the reporter has to check, in the reader\'s language (Dutch by default), plain text'),
            'test_url' => $schema->string()->max(500)->description('For testing: https link to the screen on the test environment'),
            'version' => $schema->string()->max(40)->description('Required for done: the version number, or the pull request ("PR 12") in a project without versions'),
            'reason' => $schema->string()->max(1000)->description('Reason, required for rejected and when resetting to accepted'),
        ];
    }
}

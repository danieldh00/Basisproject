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
#[Description('Zet de status van een melding: "vraag open", "in bouw" (vanuit akkoord of vraag open; "al opgepakt" = overslaan), "PR open" (na link-pr), "klaar" (versie verplicht) of "afgewezen" (reden verplicht). Terug naar "akkoord" alleen vanuit "in bouw" of "PR open" (bijvoorbeeld PR gesloten zonder merge), met een reden; die komt in het gesprek.')]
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
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $status = ReportStatus::parse(McpInput::string($input, 'status') ?? '');
        if ($status === null) {
            return Response::error((string) __('reports.status_unknown', ['statuses' => implode(', ', ReportStatus::labels())]));
        }

        // Read before the locked change: with two calls at the same moment the audit "from" can be one step behind;
        // the status lines in the conversation come from the locked row and are always exact.
        $from = $report->status;
        try {
            $report = $reports->setStatus($this->actor($request), $report, $status, McpInput::string($input, 'version'), McpInput::string($input, 'reason'));
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_status_changed', ['report' => $report->id, 'from' => $from->value, 'to' => $report->status->value]);

        return Response::json(['request' => $report->code, 'status' => $report->status->label()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van de melding (TAK-0012)')->required(),
            'status' => $schema->string()->description('Nieuwe status: vraag open, in bouw, PR open, klaar, afgewezen, of akkoord (alleen terugzetten vanuit in bouw of PR open)')->required(),
            'version' => $schema->string()->max(40)->description('Versienummer, verplicht bij klaar'),
            'reason' => $schema->string()->max(1000)->description('Reden, verplicht bij afgewezen en bij terugzetten naar akkoord'),
        ];
    }
}

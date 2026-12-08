<?php

namespace App\Domains\Mcp\Tools\Reports;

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

#[IsIdempotent(false)]
#[Name('comment-request')]
#[Description('Plaatst een reactie bij een melding (vraag, antwoord of voortgang). Een antwoord van de melder op een open vraag zet de melding terug op "akkoord".')]
final class CommentRequestTool extends Tool
{
    use ReportToolSupport;

    public function shouldRegister(): bool
    {
        return McpRoles::anyone();
    }

    public function handle(Request $request, Reports $reports, McpAudit $audit): Response
    {
        $input = $request->validate([
            'request' => ['required', 'string', 'max:64'],
            'comment' => ['required', 'string', 'max:'.ReportComment::MAX_LENGTH],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $comment = McpInput::string($input, 'comment') ?? '';
        if ($comment === '') {
            return Response::error('Een reactie mag niet leeg zijn.');
        }

        try {
            $report = $reports->comment($this->actor($request), $report, $comment);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_commented', ['report' => $report->id]);

        return Response::json(['request' => $report->code, 'status' => $report->status->label()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van de melding (TAK-0012)')->required(),
            'comment' => $schema->string()->max(ReportComment::MAX_LENGTH)->description('De reactie, platte tekst')->required(),
        ];
    }
}

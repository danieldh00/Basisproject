<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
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

#[IsIdempotent(true)]
#[Name('link-pr')]
#[Description('Koppelt een pull request aan een melding (nummer of GitHub-link) en zet de status op "PR open". Kan vanuit akkoord, vraag open en in bouw.')]
final class LinkPrTool extends Tool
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
            'pr' => ['required', 'string', 'max:300'],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $pr = self::parsePr(McpInput::string($input, 'pr') ?? '');
        if ($pr === null) {
            return Response::error((string) __('reports.pr_invalid'));
        }

        try {
            $report = $reports->linkPr($this->actor($request), $report, $pr['number'], $pr['url']);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_pr_linked', ['report' => $report->id, 'pr' => $pr['number']]);

        return Response::json(['request' => $report->code, 'status' => $report->status->label(), 'pr' => $pr['number']]);
    }

    /**
     * "123", "#123" or https://github.com/owner/repo/pull/123. Other hosts are refused: the link is shown as a link.
     *
     * @return array{number: int, url: string|null}|null
     */
    public static function parsePr(string $value): ?array
    {
        $value = trim($value);
        if (preg_match('/^#?(\d{1,9})$/', $value, $match) === 1) {
            $number = (int) $match[1];

            return $number > 0 ? ['number' => $number, 'url' => null] : null;
        }
        if (preg_match('#^https://github\.com/[A-Za-z0-9_.-]{1,100}/[A-Za-z0-9_.-]{1,100}/pull/(\d{1,9})/?$#', $value, $match) === 1) {
            $number = (int) $match[1];

            return $number > 0 ? ['number' => $number, 'url' => rtrim($value, '/')] : null;
        }

        return null;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van de melding (TAK-0012)')->required(),
            'pr' => $schema->string()->description('PR-nummer (123) of link (https://github.com/eigenaar/repo/pull/123)')->required(),
        ];
    }
}

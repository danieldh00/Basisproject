<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Report\ReportAttachment;
use App\Domains\Report\ReportException;
use App\Domains\Report\ReportImage;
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
 * A reporter adds a screenshot to their own report afterwards (ADR 0040). The status stays; the conversation gets a
 * line, so the builder sees that something was added. Images stay in the dashboard and never go to GitHub.
 */
#[IsIdempotent(false)]
#[Name('add-request-attachment')]
#[Description('Zet een schermafbeelding bij je eigen melding (png, jpg of webp, base64, max. 5 MB), met één zin wat erop staat. Kan zolang de melding niet op "klaar" of "afgewezen" staat, tot '.ReportAttachment::MAX_SCREENSHOTS.' per melding. De afbeelding blijft privé in het dashboard.')]
final class AddRequestAttachmentTool extends Tool
{
    use ReportToolSupport;

    public function shouldRegister(): bool
    {
        return McpRoles::reporter();
    }

    public function handle(Request $request, Reports $reports, McpAudit $audit): Response
    {
        $input = $request->validate([
            'request' => ['required', 'string', 'max:64'],
            'image' => ['required', 'string', 'max:7100000'],
            'description' => ['required', 'string', 'max:'.ReportAttachment::MAX_DESCRIPTION],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $user = $this->actor($request);
        // Refuse before decoding: no image work for someone else's report.
        if ($report->reporter_id !== $user->id && ! $user->isOwner()) {
            return Response::error((string) __('reports.reporter_only'));
        }
        $image = ReportImage::fromBase64(McpInput::string($input, 'image') ?? '');
        if (is_string($image)) {
            return Response::error((string) __('reports.'.$image));
        }

        try {
            $reports->addScreenshot($user, $report, $image, McpInput::string($input, 'description'));
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_screenshot_added', ['report' => $report->id]);

        return Response::json(['request' => $report->code, 'screenshot' => 'toegevoegd']);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van je melding (TAK-0012)')->required(),
            'image' => $schema->string()->description('Schermafbeelding als base64 (png, jpg of webp, max. 5 MB)')->required(),
            'description' => $schema->string()->max(ReportAttachment::MAX_DESCRIPTION)->description('Eén zin: wat staat erop')->required(),
        ];
    }
}

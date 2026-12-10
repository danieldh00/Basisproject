<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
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

#[IsIdempotent(false)]
#[Name('add-attachment')]
#[Description('Zet één mockup bij een melding als volgende optie (A, B, C …). Eén aanroep per optie, met een eigen afbeelding; zet nooit meerdere opties in één afbeelding of titel. Titel, verplicht een afbeelding (png, jpg of webp, base64, max. 5 MB) en optioneel een link naar een artifact op claude.ai of claude.com. De status gaat naar "vraag open"; de melder kiest.')]
final class AddAttachmentTool extends Tool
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
            'title' => ['required', 'string', 'max:80'],
            'image' => ['required', 'string', 'max:7100000'],
            'artifact_url' => ['nullable', 'string', 'max:300'],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }
        $title = McpInput::string($input, 'title') ?? '';
        if ($title === '') {
            return Response::error('Geef de optie een titel.');
        }
        if (preg_match('/\boptie\s+[a-z]\s*(?:,|\/|&|en|of)\s*[a-z]\b/iu', $title) === 1) {
            return Response::error((string) __('reports.option_title_multiple'));
        }
        $url = McpInput::string($input, 'artifact_url');
        $url = $url === '' ? null : $url;
        if ($url !== null && preg_match('#^https://claude\.(ai|com)/[A-Za-z0-9/_?=&.%-]{1,280}$#', $url) !== 1) {
            return Response::error((string) __('reports.artifact_url_invalid'));
        }
        $image = ReportImage::fromBase64(McpInput::string($input, 'image') ?? '');
        if (is_string($image)) {
            return Response::error((string) __('reports.'.$image));
        }

        try {
            $label = $reports->addOption($this->actor($request), $report, $title, $image, $url);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_option_added', ['report' => $report->id, 'label' => $label]);

        return Response::json(['request' => $report->code, 'option' => $label, 'status' => 'vraag open']);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van de melding (TAK-0012)')->required(),
            'title' => $schema->string()->max(80)->description('Korte titel van deze ene optie (zonder letter; de optieletter volgt vanzelf)')->required(),
            'image' => $schema->string()->description('Schermafbeelding van de mockup als base64 (png, jpg of webp, max. 5 MB)')->required(),
            'artifact_url' => $schema->string()->max(300)->description('Optioneel: link naar het artifact (https://claude.ai/… of https://claude.com/…)'),
        ];
    }
}

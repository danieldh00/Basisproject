<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use App\Domains\Report\ReportAttachment;
use App\Domains\Report\ReportException;
use App\Domains\Report\ReportImage;
use App\Domains\Report\Reports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('create-request')]
#[Description('Maakt een melding (bug of wens) voor een project dat met je gedeeld is. Beschrijf wat er gebeurt en wat je verwacht; voeg zo mogelijk schermafbeeldingen toe. De melding start op "akkoord".')]
final class CreateRequestTool extends Tool
{
    use ReportToolSupport;

    /** Base64 of all screenshots together: ~5 MB of images, leaving room in the 8 MB request body. */
    private const int MAX_SCREENSHOT_BASE64 = 7_000_000;

    public function shouldRegister(): bool
    {
        return McpRoles::reporter();
    }

    public function handle(Request $request, Reports $reports, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', Rule::in(['bug', 'wens', 'wish'])],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'],
            'priority' => ['nullable', 'string', Rule::in(['laag', 'normaal', 'hoog', 'low', 'normal', 'high'])],
            'page' => ['nullable', 'string', 'max:200'],
            'device' => ['nullable', 'string', Rule::in(['telefoon', 'pc', 'phone'])],
            'screenshots' => ['nullable', 'array', 'max:'.ReportAttachment::MAX_SCREENSHOTS],
            'screenshots.*' => ['string', 'max:7100000'],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '', $reports->visibleProjectIds($this->actor($request)));
        if ($projectId === null) {
            return $this->projectNotFound($request, $reports);
        }
        $title = McpInput::string($input, 'title') ?? '';
        $body = McpInput::string($input, 'description') ?? '';
        if ($title === '' || $body === '') {
            return Response::error('Geef een titel en een beschrijving.');
        }

        $screenshots = [];
        $raw = $input['screenshots'] ?? [];
        // One MCP call is one HTTP body, capped at 8 MB (post_max_size): screenshots together stay below that.
        $total = array_sum(array_map(static fn (mixed $base64): int => is_string($base64) ? strlen($base64) : 0, is_array($raw) ? $raw : []));
        if ($total > self::MAX_SCREENSHOT_BASE64) {
            return Response::error('De schermafbeeldingen zijn samen te groot (hoogstens 5 MB per aanroep). Verklein ze of stuur er minder.');
        }
        foreach (is_array($raw) ? $raw : [] as $index => $base64) {
            $image = ReportImage::fromBase64(is_string($base64) ? $base64 : '');
            if (is_string($image)) {
                return Response::error('Schermafbeelding '.((int) $index + 1).': '.__('reports.'.$image));
            }
            $screenshots[] = $image;
        }

        $type = McpInput::string($input, 'type') === 'bug' ? 'bug' : 'wish';
        $priority = match (McpInput::string($input, 'priority')) {
            'laag', 'low' => 'low',
            'hoog', 'high' => 'high',
            default => 'normal',
        };
        $device = match (McpInput::string($input, 'device')) {
            'telefoon', 'phone' => 'phone',
            'pc' => 'pc',
            default => null,
        };
        $page = McpInput::string($input, 'page');

        try {
            $report = $reports->create($this->actor($request), $projectId, [
                'type' => $type,
                'priority' => $priority,
                'title' => $title,
                'body' => $body,
                'page' => $page === '' ? null : $page,
                'device' => $device,
            ], $screenshots);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_created', ['report' => $report->id, 'project' => $projectId, 'screenshots' => count($screenshots)]);

        return Response::json(['request' => $report->code, 'status' => $report->status->label()]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam (bijvoorbeeld "AquaTech") of projectcode (PRJ-0003)')->required(),
            'type' => $schema->string()->enum(['bug', 'wens'])->description('bug of wens')->required(),
            'title' => $schema->string()->max(200)->description('Korte samenvatting')->required(),
            'description' => $schema->string()->max(10000)->description('Wat gebeurt er, wat verwacht je, hoe reproduceer je het')->required(),
            'priority' => $schema->string()->enum(['laag', 'normaal', 'hoog'])->description('Standaard normaal'),
            'page' => $schema->string()->max(200)->description('Op welke pagina of welk scherm'),
            'device' => $schema->string()->enum(['telefoon', 'pc'])->description('Op welk apparaat'),
            'screenshots' => $schema->array()->items($schema->string())
                ->description('Hoogstens '.ReportAttachment::MAX_SCREENSHOTS.' schermafbeeldingen als base64 (png, jpg of webp), samen max. 5 MB'),
        ];
    }
}

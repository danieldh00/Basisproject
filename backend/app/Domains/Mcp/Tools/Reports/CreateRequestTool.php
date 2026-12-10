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
#[Description(<<<'TXT'
    Maakt een melding (bug of wens) voor een project dat met je gedeeld is. De melding start op "akkoord" en een bouwer
    pakt hem op zonder terug te vragen. Vraag daarom VÓÓR deze aanroep alles uit bij de melder, in gewone taal:
    altijd waar (menupad en URL), apparaat, rol, huidige en gewenste situatie stap voor stap, wanneer het klaar is
    (1 tot 3 controleerbare zinnen), wat er niet bij hoort, prioriteit en waarom, en samenhangende TAK-nummers.
    Bij een bug ook: genummerde stappen, wat er gebeurde (foutmelding letterlijk), wanneer en hoe vaak, en bij welk
    artikel/klant/order. Bij een wens ook: wie het gebruikt en hoe vaak, moet hebben en mag ook (op volgorde), wat als
    het niet precies zo kan, voorbeelden, en of het uiterlijk verandert (eerst schermopties of bouwer vrij).
    Weet de melder iets niet, vul dan "weet ik niet" of "maakt niet uit" in; dan kiest de bouwer.
    Vraag altijd om minstens één schermafbeelding van de huidige situatie, en bij een bug ook van de foutmelding; geef
    per afbeelding een korte beschrijving. Lees de melding daarna terug aan de melder en vraag: "Kan iemand die er niet
    bij was dit bouwen zonder vragen?" Pas dan aanroepen. Ontbreekt een verplicht antwoord, dan maakt de tool niets aan
    en noemt hij wat je nog moet vragen.
    TXT)]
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
            'priority' => ['required', 'string', Rule::in(['laag', 'normaal', 'hoog', 'low', 'normal', 'high'])],
            'device' => ['required', 'string', Rule::in(['telefoon', 'pc', 'beide', 'phone', 'both'])],
            'page' => ['nullable', 'string', 'max:200'],
            ...ReportTemplate::rules(),
            'screenshots' => ['nullable', 'array', 'max:'.ReportAttachment::MAX_SCREENSHOTS],
            'no_screenshot_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '', $reports->visibleProjectIds($this->actor($request)));
        if ($projectId === null) {
            return $this->projectNotFound($request, $reports);
        }
        $title = McpInput::string($input, 'title') ?? '';
        $templateType = McpInput::string($input, 'type') === 'bug' ? 'bug' : 'wens';
        $missing = ReportTemplate::missing($input, $templateType);
        if ($title === '' || $missing !== []) {
            $ask = $title === '' ? ['titel (wat er moet gebeuren, in één zin)', ...$missing] : $missing;

            return Response::error('Nog niets aangemaakt. Vraag de melder eerst nog naar: '.implode(', ', $ask).'. Weet de melder het niet, vul dan "weet ik niet" of "maakt niet uit" in.');
        }

        $screenshots = $this->screenshots($input['screenshots'] ?? []);
        if ($screenshots instanceof Response) {
            return $screenshots;
        }
        $noScreenshot = McpInput::string($input, 'no_screenshot_reason') ?? '';
        if ($screenshots === [] && $noScreenshot === '') {
            return Response::error('Nog niets aangemaakt. Vraag de melder om minstens één schermafbeelding van de huidige situatie'.($templateType === 'bug' ? ' en van de foutmelding' : '').'. Kan dat echt niet, geef dan in no_screenshot_reason op waarom.');
        }

        $body = ReportTemplate::body($input, $templateType);
        if ($screenshots === []) {
            $body .= "\n\n## Geen schermafbeelding\n".$noScreenshot;
        }
        if (mb_strlen($body) > ReportTemplate::MAX_BODY) {
            return Response::error('De melding is te lang (hoogstens '.ReportTemplate::MAX_BODY.' tekens samen). Maak de antwoorden korter.');
        }

        $type = $templateType === 'bug' ? 'bug' : 'wish';
        $priority = match (McpInput::string($input, 'priority')) {
            'laag', 'low' => 'low',
            'hoog', 'high' => 'high',
            default => 'normal',
        };
        $device = match (McpInput::string($input, 'device')) {
            'telefoon', 'phone' => 'phone',
            'pc' => 'pc',
            default => null, // both: the description says where
        };
        $page = McpInput::string($input, 'page');
        $page = $page === null || $page === '' ? mb_substr(McpInput::string($input, 'where') ?? '', 0, 200) : $page;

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

        return Response::json(['request' => $report->code, 'status' => $report->status->label(), 'screenshots' => count($screenshots)]);
    }

    /**
     * Cleans the screenshots: each is base64, or an object with `image` (base64) and `description`.
     *
     * @return list<array{mime: string, width: int, height: int, size: int, content: string, description: string|null}>|Response
     */
    private function screenshots(mixed $raw): array|Response
    {
        $items = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $item) {
            $base64 = is_array($item) ? ($item['image'] ?? null) : $item;
            $description = is_array($item) ? ($item['description'] ?? null) : null;
            $items[] = [is_string($base64) ? $base64 : '', is_string($description) ? $description : null];
        }
        // One MCP call is one HTTP body, capped at 8 MB (post_max_size): screenshots together stay below that.
        if (array_sum(array_map(static fn (array $item): int => strlen($item[0]), $items)) > self::MAX_SCREENSHOT_BASE64) {
            return Response::error('De schermafbeeldingen zijn samen te groot (hoogstens 5 MB per aanroep). Verklein ze of stuur er minder; met add-request-attachment kun je er later één voor één bij zetten.');
        }
        $screenshots = [];
        foreach ($items as $index => [$base64, $description]) {
            $image = ReportImage::fromBase64($base64);
            if (is_string($image)) {
                return Response::error('Schermafbeelding '.($index + 1).': '.__('reports.'.$image));
            }
            $screenshots[] = [...$image, 'description' => $description];
        }

        return $screenshots;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Projectnaam (bijvoorbeeld "AquaTech") of projectcode (PRJ-0003)')->required(),
            'type' => $schema->string()->enum(['bug', 'wens'])->description('bug of wens')->required(),
            'title' => $schema->string()->max(200)->description('Wat er moet gebeuren, in één zin')->required(),
            'priority' => $schema->string()->enum(['laag', 'normaal', 'hoog'])->description('hoog = blokkeert werk, normaal = hinderlijk, laag = mooi meegenomen')->required(),
            'device' => $schema->string()->enum(['telefoon', 'pc', 'beide'])->description('Op welk apparaat')->required(),
            'page' => $schema->string()->max(200)->description('Kort menupad voor de lijst; leeg = het begin van "where"'),
            ...ReportTemplate::schema($schema),
            'screenshots' => $schema->array()->items($schema->object([
                'image' => $schema->string()->description('Base64 van een png, jpg of webp')->required(),
                'description' => $schema->string()->max(ReportAttachment::MAX_DESCRIPTION)->description('Eén zin: wat staat erop')->required(),
            ]))->description('Minstens één, hoogstens '.ReportAttachment::MAX_SCREENSHOTS.' schermafbeeldingen, samen max. 5 MB: de huidige situatie, en bij een bug ook de foutmelding'),
            'no_screenshot_reason' => $schema->string()->max(500)->description('Alleen als er echt geen schermafbeelding kan: waarom niet'),
        ];
    }
}

<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use App\Domains\RepoContext\RepoContextReader;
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
    Creates a request (bug or wish) for a project shared with you. Ask the reporter in their own language, but send every
    field in English (translate; keep UI labels and error messages verbatim). The request starts as "accepted" and a builder
    picks it up without asking back. So BEFORE this call, ask the reporter for everything, in plain language:
    always where (menu path and URL), device, role, current and desired situation step by step, done-when
    (1 to 3 checkable sentences), what is out of scope, priority and why, and related TAK numbers.
    For a bug also: numbered steps, what happened (error message verbatim), when and how often, and for which
    article/customer/order. For a wish also: who uses it and how often, must-have and nice-to-have (in order), what if
    it cannot be exactly like this, examples, and whether the look changes (screen options first, or builder decides).
    If the reporter does not know something, enter "don't know" or "doesn't matter"; the builder then decides.
    Always ask for at least one screenshot of the current situation, and for a bug also of the error message; give each
    image a short description. Then read the request back to the reporter and ask: "Could someone who was not there
    build this without questions?" Only then call. If a required answer is missing, the tool creates nothing and
    names what you still need to ask.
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

    public function handle(Request $request, Reports $reports, McpAudit $audit, RepoContextReader $repo): Response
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
        $templateType = McpInput::string($input, 'type') === 'bug' ? 'bug' : 'wish';
        $missing = ReportTemplate::missing($input, $templateType);
        if ($title === '' || $missing !== []) {
            $ask = $title === '' ? ['title (what must happen, in one sentence)', ...$missing] : $missing;

            return Response::error('Nothing created yet. First ask the reporter for: '.implode(', ', $ask).'. If the reporter does not know, enter "don\'t know" or "doesn\'t matter".');
        }

        $screenshots = $this->screenshots($input['screenshots'] ?? []);
        if ($screenshots instanceof Response) {
            return $screenshots;
        }
        $noScreenshot = McpInput::string($input, 'no_screenshot_reason') ?? '';
        if ($screenshots === [] && $noScreenshot === '') {
            return Response::error('Nothing created yet. Ask the reporter for at least one screenshot of the current situation'.($templateType === 'bug' ? ' and of the error message' : '').'. If that is really impossible, give the reason in no_screenshot_reason.');
        }

        $body = ReportTemplate::body($input, $templateType);
        if ($screenshots === []) {
            $body .= "\n\n## No screenshot\n".$noScreenshot;
        }
        if (mb_strlen($body) > ReportTemplate::MAX_BODY) {
            return Response::error('The request is too long (at most '.ReportTemplate::MAX_BODY.' characters in total). Shorten the answers.');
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

        // A hint, never a block: features that look like this one, so the reporter can say it extends something that exists.
        $existing = $repo->overlap($projectId, $title, featuresOnly: ! McpRoles::builder());

        return Response::json(['request' => $report->code, 'status' => $report->status->value, 'screenshots' => count($screenshots)]
            + ($existing === [] ? [] : ['possible_existing' => $existing, 'note' => 'These existing features look like this request. If one really overlaps, add it to the request with update-request (what exists, what is missing).']));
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
            return Response::error('The screenshots are too large together (at most 5 MB per call). Shrink them or send fewer; use add-request-attachment to add them one by one later.');
        }
        $screenshots = [];
        foreach ($items as $index => [$base64, $description]) {
            $image = ReportImage::fromBase64($base64, true);
            if (is_string($image)) {
                return Response::error('Screenshot '.($index + 1).': '.__('reports.'.$image));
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
            'project' => $schema->string()->description('Project name (for example "AquaTech") or project code (PRJ-0003)')->required(),
            'type' => $schema->string()->enum(['bug', 'wish'])->description('bug or wish')->required(),
            'title' => $schema->string()->max(200)->description('What must happen, in one sentence')->required(),
            'priority' => $schema->string()->enum(['low', 'normal', 'high'])->description('high = blocks work, normal = annoying, low = nice to have')->required(),
            'device' => $schema->string()->enum(['phone', 'pc', 'both'])->description('On which device')->required(),
            'page' => $schema->string()->max(200)->description('Short menu path for the list; empty = the start of "where"'),
            ...ReportTemplate::schema($schema),
            'screenshots' => $schema->array()->items($schema->object([
                'image' => $schema->string()->description('Base64 of the original full colour screenshot (png, jpg or webp, at least 600 x 300 px, not cropped)')->required(),
                'description' => $schema->string()->max(ReportAttachment::MAX_DESCRIPTION)->description('One sentence: what is on it')->required(),
            ]))->description('At least one, at most '.ReportAttachment::MAX_SCREENSHOTS.' screenshots, max 5 MB together: the current situation, and for a bug also the error message'),
            'no_screenshot_reason' => $schema->string()->max(500)->description('Only if a screenshot is really impossible: why not'),
        ];
    }
}

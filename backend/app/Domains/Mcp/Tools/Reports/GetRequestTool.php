<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Report\ReportAttachment;
use App\Domains\Report\Reports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('get-request')]
#[Description('Eén melding volledig: alle velden, de beschrijving met de ingevulde vragen (koppen ##), alle reacties en statuswijzigingen, en de afbeeldingen (schermafbeeldingen met hun beschrijving en opties A, B, C) als afbeelding. Lees bij een bouw alles, ook de afbeeldingen.')]
final class GetRequestTool extends Tool
{
    use ReportToolSupport;

    /** Images per answer: every screenshot and every option a report can hold, so no option is ever left out. */
    private const int MAX_IMAGES = ReportAttachment::MAX_SCREENSHOTS + ReportAttachment::MAX_OPTIONS;

    /** Raw image bytes per answer: decoded, re-encoded and wrapped in JSON this stays well under the 256M memory limit. */
    private const int MAX_IMAGE_BYTES = 20 * 1024 * 1024;

    public function shouldRegister(): bool
    {
        return McpRoles::anyone();
    }

    public function handle(Request $request, Reports $reports): Response|ResponseFactory
    {
        $input = $request->validate(['request' => ['required', 'string', 'max:64']]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }

        $responses = [Response::json(['request' => $reports->detail($report, $this->actor($request))])];
        $images = $reports->images($report, self::MAX_IMAGES, self::MAX_IMAGE_BYTES);
        foreach ($images['images'] as $image) {
            $caption = $image['kind'] === 'option' ? 'Optie '.$image['label'] : 'Schermafbeelding';
            $responses[] = Response::text($caption.($image['title'] !== null ? ': '.$image['title'] : ':'));
            $responses[] = Response::image($image['data'], $image['mime']);
        }
        if ($images['skipped'] > 0) {
            $responses[] = Response::text($images['skipped'].' afbeelding(en) niet meegestuurd: samen te groot voor één antwoord. Ze staan wel in de lijst attachments en in het dashboard.');
        }

        return new ResponseFactory($responses);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code van de melding (TAK-0012)')->required(),
        ];
    }
}

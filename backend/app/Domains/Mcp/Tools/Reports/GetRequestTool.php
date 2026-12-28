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
#[Description('One request in full: all fields, the description with the answered questions (## headings), all comments and status changes, and the images (screenshots with their description, and options A, B, C). For a test: "test" (url, instructions, round, claude_may_approve: whether approve-request works for this project) and "approval" (state, approved_by, approved_at, approved_via dashboard or mcp, connection_account, and test_report_comment_id: the comment with the test report of an approval by Claude). When building, read everything, images included.')]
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

        $responses = [Response::json(['request' => $reports->detail($report, $this->actor($request))]
            + ($report->github_issue_number === null ? [] : ['github_note' => ListOpenRequestsTool::GITHUB_NOTE]))];
        $images = $reports->images($report, self::MAX_IMAGES, self::MAX_IMAGE_BYTES);
        foreach ($images['images'] as $image) {
            $caption = $image['kind'] === 'option' ? 'Option '.$image['label'] : 'Screenshot';
            $responses[] = Response::text($caption.($image['title'] !== null ? ': '.$image['title'] : ':'));
            $responses[] = Response::image($image['data'], $image['mime']);
        }
        if ($images['skipped'] > 0) {
            $responses[] = Response::text($images['skipped'].' image(s) not sent: together too large for one answer. They are in the attachments list and in the dashboard.');
        }

        return new ResponseFactory($responses);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Request code (TAK-0012)')->required(),
        ];
    }
}

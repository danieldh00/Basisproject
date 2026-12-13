<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Report\ReportException;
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

/**
 * A reporter rewrites their own report (ADR 0040): what turns out to be missing goes into the report itself, so the
 * builder reads one complete text instead of hunting through replies. Only the given fields change.
 */
#[IsIdempotent(true)]
#[Name('update-request')]
#[Description('Edits your own request while it is not "done" or "rejected". If something is added or no longer true, put it in the request itself, not only in a comment. First read the current text with get-request and send back the full new description (keep the ## headings). Only the fields you pass change. A new wish is a new request (create-request).')]
final class UpdateRequestTool extends Tool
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
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:'.ReportTemplate::MAX_BODY],
            'priority' => ['nullable', 'string', Rule::in(['laag', 'normaal', 'hoog', 'low', 'normal', 'high'])],
            'page' => ['nullable', 'string', 'max:200'],
            'device' => ['nullable', 'string', Rule::in(['telefoon', 'pc', 'beide', 'phone', 'both'])],
        ]);
        $report = $this->report($request, $reports, McpInput::string($input, 'request') ?? '');
        if ($report instanceof Response) {
            return $report;
        }

        $changes = [];
        foreach (['title' => 'title', 'description' => 'body', 'page' => 'page'] as $argument => $field) {
            $value = McpInput::string($input, $argument);
            if ($value !== null && $value !== '') {
                $changes[$field] = $value;
            }
        }
        $priority = McpInput::string($input, 'priority');
        if ($priority !== null && $priority !== '') {
            $changes['priority'] = match ($priority) {
                'laag', 'low' => 'low',
                'hoog', 'high' => 'high',
                default => 'normal',
            };
        }
        $device = McpInput::string($input, 'device');
        if ($device !== null && $device !== '') {
            $changes['device'] = match ($device) {
                'telefoon', 'phone' => 'phone',
                'pc' => 'pc',
                default => null,
            };
        }

        try {
            $updated = $reports->update($this->actor($request), $report, $changes);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($request, 'report_updated', ['report' => $report->id, 'fields' => implode(',', array_keys($changes))]);

        return Response::json(['request' => $updated->code, 'status' => $updated->status->value, 'updated' => array_keys($changes)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('Code of your request (TAK-0012)')->required(),
            'title' => $schema->string()->max(200)->description('New title'),
            'description' => $schema->string()->max(ReportTemplate::MAX_BODY)->description('The full new description (replaces the old one)'),
            'priority' => $schema->string()->enum(['low', 'normal', 'high'])->description('New priority'),
            'page' => $schema->string()->max(200)->description('New menu path'),
            'device' => $schema->string()->enum(['phone', 'pc', 'both'])->description('New device'),
        ];
    }
}

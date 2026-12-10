<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
#[Name('list-open-requests')]
#[Description('Lijst van meldingen (bugs en wensen, code TAK-0001) van je projecten, laatst gewijzigd eerst. Zonder status: alle open meldingen.')]
final class ListOpenRequestsTool extends Tool
{
    use ReportToolSupport;

    /** Rows per answer; a project can hold up to 500 open reports. */
    private const int MAX_ROWS = 100;

    public function shouldRegister(): bool
    {
        return McpRoles::anyone();
    }

    public function handle(Request $request, Reports $reports): Response
    {
        $input = $request->validate([
            'status' => ['nullable', 'string', 'max:20'],
            'since' => ['nullable', 'string', 'max:40'],
            'project' => ['nullable', 'string', 'max:64'],
        ]);

        $statuses = [];
        $statusText = McpInput::string($input, 'status');
        if ($statusText !== null && $statusText !== '') {
            $status = ReportStatus::parse($statusText);
            if ($status === null) {
                return Response::error((string) __('reports.status_unknown', ['statuses' => implode(', ', ReportStatus::labels())]));
            }
            $statuses = [$status];
        }

        $since = null;
        $sinceText = McpInput::string($input, 'since');
        if ($sinceText !== null && $sinceText !== '') {
            try {
                // UTC: the query binds the moment without its offset, so it must already be in the database time zone.
                $since = CarbonImmutable::parse($sinceText, 'Europe/Amsterdam')->utc();
            } catch (Throwable) {
                return Response::error('Ongeldige datum bij since. Gebruik bijvoorbeeld 2026-12-07T21:00:00+01:00.');
            }
        }

        $projectId = null;
        $projectText = McpInput::string($input, 'project');
        if ($projectText !== null && $projectText !== '') {
            $projectId = ProjectWork::resolve($projectText, $reports->visibleProjectIds($this->actor($request)));
            if ($projectId === null || ! $reports->canSeeProject($this->actor($request), $projectId)) {
                return $this->projectNotFound($request, $reports);
            }
        }

        // One extra row tells whether the list was cut off, so the caller knows to filter.
        $list = $reports->list($this->actor($request), $statuses, $since, $projectId, self::MAX_ROWS + 1);
        $truncated = count($list) > self::MAX_ROWS;

        return Response::json(['requests' => array_slice($list, 0, self::MAX_ROWS), 'truncated' => $truncated]
            + ($truncated ? ['note' => 'Meer dan '.self::MAX_ROWS.' meldingen: filter op project, status of since.'] : []));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->description('Eén status: '.implode(', ', ReportStatus::labels()).'. Leeg = alle open meldingen.'),
            'since' => $schema->string()->description('Alleen meldingen gewijzigd na dit moment (ISO 8601).'),
            'project' => $schema->string()->description('Alleen dit project: naam ("AquaTech") of code (PRJ-0003).'),
        ];
    }
}

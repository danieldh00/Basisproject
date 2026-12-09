<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\TaskQueries;
use App\Domains\Project\TaskStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * The tasks on the boards of your projects (ADR 0037), so a builder's routine can pick up ordinary tasks next to reports.
 */
#[IsReadOnly]
#[Name('list-tasks')]
#[Description('Taken op het takenbord van je projecten, per project in bordvolgorde, met id, project, sectie, titel, status, toelichting (ingekort), GitHub-issue, gekoppelde PR en aantal reacties. Zonder status: alle open taken (te doen, bezig, wacht). Taken van meldingen (TAK-…) staan hier niet: die haal je op met list-open-requests.')]
final class ListTasksTool extends Tool
{
    use TaskToolSupport;

    /** The owner and builders (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    public function handle(Request $request, TaskQueries $queries): Response
    {
        $input = $request->validate([
            'project' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', Rule::enum(TaskStatus::class)],
        ]);

        $projectId = null;
        $reference = McpInput::string($input, 'project');
        if ($reference !== null && $reference !== '') {
            $projectId = $this->projectFrom($request, $reference);
            if ($projectId instanceof Response) {
                return $projectId;
            }
        }
        $status = TaskStatus::tryFrom(McpInput::string($input, 'status') ?? '');

        $list = $queries->list($projectId, $this->visibleProjects($request), $status);

        return Response::json($list + ($list['truncated'] ? ['note' => 'Meer dan '.TaskQueries::LIST_LIMIT.' taken: filter op project of status.'] : []));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Alleen dit project: naam ("AquaTech"), code (PRJ-0003) of id. Leeg = al je projecten.'),
            'status' => $schema->string()->enum(array_map(static fn (TaskStatus $status): string => $status->value, TaskStatus::cases()))
                ->description('todo (te doen), doing (bezig), waiting (wacht) of done (afgerond). Leeg = alle open taken.'),
        ];
    }
}

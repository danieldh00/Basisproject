<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectStatus;
use App\Domains\Project\ProjectWork;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Name('update-project')]
#[Description('Changes status, manual progress and/or description of a project. Omitted fields stay the same. If the project has tasks, the shown progress follows the tasks.')]
final class UpdateProjectTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'description' => ['sometimes', 'string', 'max:10000'],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '');
        if ($projectId === null) {
            return Response::error(__('mcp.project_not_found'));
        }
        if (! isset($input['status']) && ! isset($input['progress']) && ! isset($input['description'])) {
            return Response::error(__('mcp.nothing_to_change'));
        }

        $project = $work->update(
            $projectId,
            ProjectStatus::tryFrom(McpInput::string($input, 'status') ?? ''),
            McpInput::int($input, 'progress'),
            McpInput::string($input, 'description'),
        );
        $audit->record($request, 'project_updated', [
            'project' => $projectId,
            'fields' => implode(',', array_keys(array_intersect_key($input, array_flip(['status', 'progress', 'description'])))),
        ]);

        return Response::json(['project' => $project]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project name (e.g. "AquaTech"), project code (PRJ-0003) or id')->required(),
            'status' => $schema->string()->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('planned, active, on_hold or done'),
            'progress' => $schema->integer()->min(0)->max(100)->description('Manual progress in percent'),
            'description' => $schema->string()->max(10000)->description('New description; empty text clears it'),
        ];
    }
}

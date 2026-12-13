<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectPriority;
use App\Domains\Project\ProjectStatus;
use App\Domains\Project\ProjectWork;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Creates a project with the same rules and side effects as the SPA (ProjectWork::create). Only the owner may do
 * this: the tool is hidden for other accounts and refuses them as well.
 */
#[IsIdempotent(false)]
#[Name('create-project')]
#[Description('Creates a new project (code PRJ-0001). Check with list-projects first that it does not exist yet. With github_repo (owner/repo) issues and activity follow automatically.')]
final class CreateProjectTool extends Tool
{
    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        if (! McpRoles::owner()) {
            return Response::error(__('mcp.owner_only'));
        }

        $input = $request->validate(ProjectWork::createRules());
        $attributes = array_intersect_key($input, array_flip(['name', 'description', 'status', 'priority', 'progress', 'github_repo']));
        foreach (['name', 'description', 'github_repo'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $value = McpInput::string($attributes, $field);
                $attributes[$field] = $value === '' && $field !== 'name' ? null : $value;
            }
        }

        $project = $work->create($attributes);
        $audit->record($request, 'project_created', ['project' => is_string($project['id'] ?? null) ? $project['id'] : null]);

        return Response::json(['project' => $project]);
    }

    /** Only the owner sees this tool (laravel/mcp calls this before listing it). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(200)->description('Project name')->required(),
            'description' => $schema->string()->max(10000)->description('Description (optional)'),
            'status' => $schema->string()->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('planned (default), active, on_hold or done'),
            'priority' => $schema->string()->enum(array_column(ProjectPriority::cases(), 'value'))
                ->description('low, normal (default) or high'),
            'progress' => $schema->integer()->min(0)->max(100)->description('Manual progress in percent'),
            'github_repo' => $schema->string()->max(140)->description('GitHub repository as owner/repo (optional)'),
        ];
    }
}

<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Project\ProjectPriority;
use App\Domains\Project\ProjectStatus;
use App\Domains\Project\ProjectWork;
use App\Models\User;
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
#[Description('Maakt een nieuw project aan (code PRJ-0001). Controleer eerst met list-projects of het project al bestaat. Met github_repo (eigenaar/repo) volgen issues en activiteit vanzelf.')]
final class CreateProjectTool extends Tool
{
    public function handle(Request $request, ProjectWork $work, McpAudit $audit): Response
    {
        if (! self::isOwner($request)) {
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
    public function shouldRegister(Request $request): bool
    {
        return self::isOwner($request);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(200)->description('Naam van het project')->required(),
            'description' => $schema->string()->max(10000)->description('Beschrijving (optioneel)'),
            'status' => $schema->string()->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('planned = gepland (standaard), active = actief, on_hold = gepauzeerd, done = afgerond'),
            'priority' => $schema->string()->enum(array_column(ProjectPriority::cases(), 'value'))
                ->description('low, normal (standaard) of high'),
            'progress' => $schema->integer()->min(0)->max(100)->description('Handmatige voortgang in procenten'),
            'github_repo' => $schema->string()->max(140)->description('GitHub-repository als eigenaar/repo (optioneel)'),
        ];
    }

    /**
     * The signed-in account is the owner. Without a role column (one user) everyone signed in is the owner;
     * with roles only `owner` passes. Replace with User::isOwner() once roles are on master.
     */
    private static function isOwner(Request $request): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false;
        }
        // Raw attribute: before roles existed the column is absent (single user = owner); with roles it holds 'owner'.
        $attributes = $user->getAttributes();

        return ! array_key_exists('role', $attributes) || $attributes['role'] === 'owner';
    }
}

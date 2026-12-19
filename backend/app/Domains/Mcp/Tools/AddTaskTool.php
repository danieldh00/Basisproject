<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectWork;
use App\Domains\Project\TaskStatus;
use App\Domains\RepoContext\RepoContextReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent(false)]
#[Name('add-task')]
#[Description("Adds a task at the end of a project's task list, or at the end of a section (e.g. \"Home\"). A section that does not exist yet is created. Optional description and board status. Write title and description in English, even if the user speaks Dutch.")]
final class AddTaskTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work, McpAudit $audit, RepoContextReader $repo): Response
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:500'],
            'section' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'nullable', Rule::in([TaskStatus::Todo->value, TaskStatus::Doing->value, TaskStatus::Waiting->value])],
        ]);
        $projectId = ProjectWork::resolve(McpInput::string($input, 'project') ?? '');
        if ($projectId === null) {
            return Response::error(__('mcp.project_not_found'));
        }

        $sectionName = trim(McpInput::string($input, 'section') ?? '');
        $description = trim(McpInput::string($input, 'description') ?? '');
        $status = TaskStatus::tryFrom(McpInput::string($input, 'status') ?? '') ?? TaskStatus::Todo;
        $title = McpInput::string($input, 'title') ?? '';
        // One transaction under the project-row lock: a refused task (500 limit) leaves no new empty
        // section behind, and two calls with the same new section name cannot both try to create it.
        $task = DB::transaction(function () use ($work, $projectId, $sectionName, $title, $description, $status): array {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
            $sectionId = $sectionName === '' ? null : $work->sectionByName($projectId, $sectionName);

            return $work->addTask($projectId, $title, $sectionId, $description === '' ? null : $description, $status);
        });
        $audit->record($request, 'task_added', ['project' => $projectId, 'task' => $task['id']]);

        $existing = $repo->overlap($projectId, $title);

        return Response::json(['project' => $work->label($projectId), 'task' => $task] + ($existing === [] ? [] : ['possible_existing' => $existing, 'note' => 'These existing features look like this task. Check them (get-repo-context, search-repo) and mention the overlap in the task if it is real.']));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project name (e.g. "AquaTech"), project code (PRJ-0003) or id')->required(),
            'title' => $schema->string()->max(500)->description('Short, concrete task, without the section name in front')->required(),
            'section' => $schema->string()->max(100)->description('Optional: section name (as in get-project under sections)'),
            'description' => $schema->string()->max(10000)->description('Optional: description under the title on the card'),
            'status' => $schema->string()->enum(['todo', 'doing', 'waiting'])->description('Optional: todo (default), doing or waiting'),
        ];
    }
}

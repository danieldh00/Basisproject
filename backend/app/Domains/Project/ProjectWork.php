<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Project and task operations for other domains (the MCP connector, P5) and the task controllers.
 * Other domains use this service, never the Project or Task models (docs/ARCHITECTUUR.md).
 * A project can be referred to by its id or by its code (PRJ-0003); both resolve the same project.
 */
final class ProjectWork
{
    /** A chat client asks for small lists; the board in the SPA has its own (larger) limit. */
    public const int LIST_LIMIT = 100;

    /**
     * Non-archived projects in board order, optionally one status.
     *
     * @return list<array<string, mixed>> the ProjectResource shape
     */
    public function list(?ProjectStatus $status): array
    {
        $projects = Project::inBoardOrder(Project::queryForApi())
            ->whereNull('archived_at')
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->limit(self::LIST_LIMIT)
            ->get();

        return ProjectResource::collection($projects);
    }

    /**
     * One project (archived included) with its tasks in list order, or null when unknown.
     *
     * @return array<string, mixed>|null the ProjectResource shape plus `sections` and `tasks`
     */
    public function find(string $reference): ?array
    {
        $id = self::resolve($reference);
        if ($id === null) {
            return null;
        }

        $tasks = Task::forProject($id)->limit(Task::MAX_PER_PROJECT)->get();
        $sections = TaskSection::forProject($id)->limit(TaskSection::MAX_PER_PROJECT)->get();

        return [
            ...ProjectResource::make(Project::findForApi($id)),
            'sections' => array_values($sections->map(TaskSectionResource::make(...))->all()),
            'tasks' => array_values($tasks->map(TaskResource::make(...))->all()),
        ];
    }

    /**
     * Creates a project, the same way as the SPA (POST /api/projects). With a GitHub repository the issue sync and
     * the activity fetch start right away. `number` (the PRJ code) is filled by the database.
     *
     * @param  array<string, mixed>  $attributes  validated with createRules()
     * @return array<string, mixed> the ProjectResource shape
     */
    public function create(array $attributes): array
    {
        $tags = TagName::fromValidated($attributes['tags'] ?? null);
        unset($attributes['tags']);
        $project = DB::transaction(function () use ($attributes, $tags): Project {
            $project = Project::query()->create($attributes);
            if ($tags !== null) {
                TagLinks::setForProject($project->id, $tags);
            }

            return $project;
        });
        if ($project->github_repo !== null) {
            SyncGithubIssuesJob::dispatch($project->id);
            FetchGithubActivityJob::dispatch($project->id);
        }

        return ProjectResource::make(Project::findForApi($project->id));
    }

    /**
     * The rules for a new project, shared by the SPA (StoreProjectRequest) and the MCP tool create-project.
     *
     * @return array<string, mixed>
     */
    public static function createRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            'priority' => ['sometimes', Rule::enum(ProjectPriority::class)],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'github_repo' => ['nullable', 'string', 'max:140', 'regex:'.Project::GITHUB_REPO_PATTERN, 'not_regex:/\/\.\.?$/'],
            ...TagName::listRules(),
        ];
    }

    /**
     * Adds a task at the end of the project's list, or at the end of a section, with a status. Throws ValidationException at the
     * task limit; an unknown section of this project is a 404.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, created_at: string, updated_at: string}
     */
    public function addTask(string $projectId, string $title, ?string $sectionId = null, ?string $description = null, TaskStatus $status = TaskStatus::Todo): array
    {
        // Same project-row lock as GithubIssueSync::apply(), so the limit and positions stay consistent. Creating and
        // moving to the end of the section share one transaction, so the lock is held until the task is in place.
        return DB::transaction(function () use ($projectId, $title, $sectionId, $description, $status): array {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
            if (Task::query()->where('project_id', $projectId)->count() >= Task::MAX_PER_PROJECT) {
                throw ValidationException::withMessages(['title' => __('tasks.limit', ['max' => Task::MAX_PER_PROJECT])]);
            }

            if ($sectionId !== null) {
                TaskSection::findForApi($projectId, $sectionId);
            }

            $task = new Task(['title' => $title]);
            $task->project_id = $projectId;
            $task->section_id = $sectionId;
            $task->description = $description;
            $status->applyTo($task);
            $task->position = Task::nextPosition($projectId);
            $task->save();
            if ($sectionId !== null) {
                // A new task goes to the end of its own section, not to the end of the whole list.
                return app(TaskOrganizer::class)->moveTask($projectId, $task->id, $sectionId, null);
            }

            return TaskResource::make(Task::findForApi($projectId, $task->id));
        });
    }

    /**
     * Marks a task done or open. GitHub issue tasks are refused (ValidationException): GitHub is their source.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, created_at: string, updated_at: string}
     */
    public function setTaskDone(string $projectId, string $taskId, bool $done): array
    {
        $task = Task::findForApi($projectId, $taskId);
        self::refuseGithubTask($task, 'done');
        self::applyDone($task, $done);
        $task->save();

        return TaskResource::make($task);
    }

    /**
     * Changes the status, the manual progress and/or the description; null leaves a field as it is.
     * The GitHub repository and the name stay with the SPA.
     *
     * @return array<string, mixed> the ProjectResource shape
     */
    public function update(string $projectId, ?ProjectStatus $status, ?int $progress, ?string $description): array
    {
        $project = Project::findForApi($projectId);
        if ($status !== null) {
            $project->status = $status;
        }
        if ($progress !== null) {
            $project->progress = $progress;
        }
        if ($description !== null) {
            $project->description = $description === '' ? null : $description;
        }
        $project->save();

        return ProjectResource::make($project);
    }

    /**
     * Locks the project row until the end of the transaction, so caps per project hold for parallel calls.
     * Returns false when the project does not exist or is archived (nothing new is added to an archived project).
     */
    public function lockActive(string $projectId): bool
    {
        return Project::query()->whereKey($projectId)->whereNull('archived_at')->lockForUpdate()->value('id') !== null;
    }

    /**
     * "PRJ-0003 Naam" per project id, in one query; for other domains that show which project something belongs to.
     *
     * @param  array<mixed>  $projectIds
     * @return array<string, string>
     */
    public function labels(array $projectIds): array
    {
        $labels = [];
        foreach (Project::query()->select(['id', 'number', 'name'])->whereIn('id', $projectIds)->get() as $project) {
            $labels[$project->id] = $project->code.' '.$project->name;
        }

        return $labels;
    }

    /**
     * The section id for a name, made when the project has none by that name yet (MCP add-task).
     */
    public function sectionByName(string $projectId, string $name): string
    {
        $existing = TaskSection::idByName($projectId, $name);

        return $existing ?? app(TaskOrganizer::class)->addSection($projectId, $name)['id'];
    }

    /** The id of a project for an id or a code (PRJ-0003, case-insensitive), or null when unknown. */
    public static function resolve(string $reference): ?string
    {
        $reference = trim($reference);
        if (preg_match('/^PRJ-(\d{1,9})$/i', $reference, $match) === 1) {
            $id = Project::query()->where('number', (int) $match[1])->value('id');
        } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) === 1) {
            $id = Project::query()->whereKey(strtolower($reference))->value('id');
        } else {
            return null;
        }

        return is_string($id) ? $id : null;
    }

    /** GitHub is the source of an issue task's title and state (ADR 0017); only its place in the list is ours. */
    public static function refuseGithubTask(Task $task, string $field): void
    {
        if ($task->github_issue_number !== null) {
            throw ValidationException::withMessages([$field => __('tasks.github_managed', ['number' => $task->github_issue_number])]);
        }
    }

    /** Sets done_at; marking a done task done again keeps the original time. */
    public static function applyDone(Task $task, bool $done): void
    {
        if ($done !== ($task->done_at !== null)) {
            ($done ? TaskStatus::Done : TaskStatus::Todo)->applyTo($task);
        }
    }
}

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

    public function __construct(private readonly TaskOrganizer $organizer) {}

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
     * One project (archived included) with its tasks in list order, or null when unknown. A long task description is cut,
     * as in list-tasks: the board of a busy project would fill the conversation of a chat client.
     *
     * @return array<string, mixed>|null the ProjectResource shape plus `sections` and `tasks`
     */
    public function find(string $reference): ?array
    {
        $id = self::resolve($reference);
        if ($id === null) {
            return null;
        }

        $tasks = Task::onBoard($id)->limit(Task::MAX_PER_PROJECT)->get();
        $sections = TaskSection::forProject($id)->limit(TaskSection::MAX_PER_PROJECT)->get();

        return [
            ...ProjectResource::make(Project::findForApi($id)),
            'sections' => array_values($sections->map(TaskSectionResource::make(...))->all()),
            'tasks' => array_values($tasks->map(static function (Task $task): array {
                $row = TaskResource::make($task);

                return ['description' => TaskQueries::preview($row['description'])] + $row;
            })->all()),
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
        // A status chosen at creation is by hand: it does not follow the activity.
        if (isset($attributes['status']) && ! isset($attributes['status_auto'])) {
            $attributes['status_auto'] = false;
        }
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
            'status_auto' => ['sometimes', 'boolean'],
            'github_repo' => ['nullable', 'string', 'max:140', 'regex:'.Project::GITHUB_REPO_PATTERN, 'not_regex:/\/\.\.?$/'],
            ...TagName::listRules(),
        ];
    }

    /**
     * Adds a task at the end of the project's list, or at the end of a section, with a status. Throws ValidationException at the
     * task limit; an unknown section of this project is a 404.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, report_id: string|null, pr_number: int|null, pr_url: string|null, comment_count: int, archived_at: string|null, created_at: string, updated_at: string}
     */
    public function addTask(string $projectId, string $title, ?string $sectionId = null, ?string $description = null, TaskStatus $status = TaskStatus::Todo): array
    {
        // Same project-row lock as GithubIssueSync::apply(), so the limit and positions stay consistent. Creating and
        // moving to the end of the section share one transaction, so the lock is held until the task is in place.
        return DB::transaction(function () use ($projectId, $title, $sectionId, $description, $status): array {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
            if (Task::countOnBoard($projectId) >= Task::MAX_PER_PROJECT) {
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
                // A new task goes to the end of its own section, not to the end of the whole list
                // (renumbers the project's tasks; at most 500, in one statement).
                return $this->organizer->moveTask($projectId, $task->id, $sectionId, null);
            }

            return TaskResource::make(Task::findForApi($projectId, $task->id));
        });
    }

    /**
     * Marks a task done or open. GitHub issue tasks are refused (ValidationException): GitHub is their source.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, report_id: string|null, pr_number: int|null, pr_url: string|null, comment_count: int, archived_at: string|null, created_at: string, updated_at: string}
     */
    public function setTaskDone(string $projectId, string $taskId, bool $done): array
    {
        return DB::transaction(static function () use ($projectId, $taskId, $done): array {
            $task = Task::lockForApi($projectId, $taskId);
            self::refuseGithubTask($task, 'done');
            self::applyDone($task, $done);
            $task->save();

            return TaskResource::make($task);
        });
    }

    /**
     * Sets the board status of a task (todo, doing, waiting or done; ADR 0031). An open GitHub issue task may change
     * between the open columns only; a task a reporter filed never (its status follows its conversation, ADR 0033). Refusals are a
     * ValidationException, an unknown task a ModelNotFoundException.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, report_id: string|null, pr_number: int|null, pr_url: string|null, comment_count: int, archived_at: string|null, created_at: string, updated_at: string}
     */
    public function setTaskStatus(string $projectId, string $taskId, TaskStatus $status): array
    {
        return DB::transaction(static function () use ($projectId, $taskId, $status): array {
            $task = Task::lockForApi($projectId, $taskId);
            if ($status === TaskStatus::Done || $task->done_at !== null || $task->reporter_id !== null) {
                self::refuseGithubTask($task, 'status');
            }
            $status->applyTo($task);
            $task->save();

            return TaskResource::make($task);
        });
    }

    /**
     * The position for a new report at the end of the board (ADR 0055: a report is a task row), or null when the board is
     * full (a reporter cannot clear the board). Call inside the report's transaction, after the project row is locked.
     */
    public function nextBoardPosition(string $projectId): ?int
    {
        DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
        if (Task::countOnBoard($projectId) >= Task::MAX_PER_PROJECT) {
            return null;
        }

        return Task::nextPosition($projectId);
    }

    /**
     * Changes the status, the manual progress and/or the description; null leaves a field as it is.
     * The GitHub repository and the name stay with the SPA.
     *
     * @return array<string, mixed> the ProjectResource shape
     */
    public function update(string $projectId, ?ProjectStatus $status, ?int $progress, ?string $description, ?bool $statusAuto = null): array
    {
        $project = Project::findForApi($projectId);
        if ($status !== null) {
            $project->status = $status;
            // A status set by hand stops the automatic status, unless asked otherwise.
            $project->status_auto = $statusAuto ?? false;
        } elseif ($statusAuto !== null) {
            $project->status_auto = $statusAuto;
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
     * Ids of the archived projects: their tasks are no open work (lists and counters leave them out).
     *
     * @return list<string>
     */
    public function archivedIds(): array
    {
        /** @var list<string> $ids */
        $ids = Project::query()->whereNotNull('archived_at')->pluck('id')->all();

        return $ids;
    }

    /** Whether the owner allows Claude to approve a tested request of this project through MCP (ADR 0094). */
    public function claudeMayApprove(string $projectId): bool
    {
        return Project::query()->whereKey($projectId)->where('claude_may_approve', true)->exists();
    }

    /** Whether the project exists and is not archived: a ticket made by the status monitor needs a live board (ADR 0071). */
    public function acceptsTickets(string $projectId): bool
    {
        return Project::query()->whereKey($projectId)->whereNull('archived_at')->exists();
    }

    /**
     * Which of these tasks still exist and are open (not done, not archived), in one query; for the status monitor, which
     * decides whether a repeated problem needs a new ticket (ADR 0071).
     *
     * @param  list<string>  $taskIds
     * @return list<string>
     */
    public function openTaskIds(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }
        /** @var list<string> $ids */
        $ids = Task::query()->whereIn('id', $taskIds)->whereNull('done_at')->whereNull('archived_at')->pluck('id')->all();

        return $ids;
    }

    /** Adds a line to the end of a task's description (cut at the limit of 10000 characters); a missing task is skipped. */
    public function appendToTask(string $taskId, string $note): void
    {
        DB::update(
            "UPDATE project_tasks SET description = left(coalesce(description || E'\\n\\n', '') || ?, 10000), updated_at = ? WHERE id = ?",
            [$note, now(), $taskId],
        );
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

        return $existing ?? $this->organizer->addSection($projectId, $name)['id'];
    }

    /**
     * "PRJ-0003 Naam" of the non-archived projects (optionally only $within), in board order: the choices a chat client
     * gets back when it named a project that was not found.
     *
     * @param  list<string>|null  $within
     * @return list<string>
     */
    public function choices(?array $within, int $limit = 20): array
    {
        $projects = Project::inBoardOrder(Project::query()->select(['id', 'number', 'name', 'status', 'priority']))
            ->whereNull('archived_at')
            ->when($within !== null, fn ($query) => $query->whereIn('id', $within ?? []))
            ->limit($limit)
            ->get();

        return array_values($projects->map(fn (Project $project): string => $project->code.' '.$project->name)->all());
    }

    /**
     * "PRJ-0003 Naam" of one project: written tools echo it, so a name that matched an unexpected project shows at once.
     */
    public function label(string $projectId): string
    {
        $project = Project::query()->select(['id', 'number', 'name'])->findOrFail($projectId);

        return $project->code.' '.$project->name;
    }

    /**
     * The id of a project for an id, a code (PRJ-0003, case-insensitive, also with the name after it) or a name, or null when unknown or ambiguous.
     * A name is what people say in a chat ("AquaTech", "aquatech hub"): it matches a non-archived project by its name or
     * repository name, ignoring case, spaces and punctuation; failing that, the one project whose name contains it.
     * Two candidates give null, so a vague name never picks the wrong project. $within limits the candidates
     * (a member's shared projects), so a project someone may not see never makes their name ambiguous.
     *
     * With $activeOnly an archived project is unknown for a code or id too (a name never matches one).
     *
     * @param  list<string>|null  $within  project ids to choose from; null = every project
     */
    public static function resolve(string $reference, ?array $within = null, bool $activeOnly = false): ?string
    {
        $reference = trim($reference);
        $projects = Project::query()->when($activeOnly, fn ($query) => $query->whereNull('archived_at'));
        if (preg_match('/^PRJ-?(\d{1,9})(?:\s|$)/i', $reference, $match) === 1) { // also "PRJ-0003 Naam" from the choices
            $id = $projects->where('number', (int) $match[1])->value('id');
        } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) === 1) {
            $id = $projects->whereKey(strtolower($reference))->value('id');
        } else {
            return self::resolveName($reference, $within);
        }

        return is_string($id) && ($within === null || in_array($id, $within, true)) ? $id : null;
    }

    /**
     * @param  list<string>|null  $within
     */
    private static function resolveName(string $name, ?array $within): ?string
    {
        $wanted = self::normalizeName($name);
        if (mb_strlen($wanted) < 2) {
            return null;
        }
        $projects = Project::query()->select(['id', 'name', 'github_repo'])
            ->whereNull('archived_at')
            ->when($within !== null, fn ($query) => $query->whereIn('id', $within ?? []))
            ->limit(1000)
            ->get();

        $exact = $projects->filter(fn (Project $project): bool => self::normalizeName($project->name) === $wanted);
        if ($exact->isEmpty()) {
            $exact = $projects->filter(fn (Project $project): bool => $project->github_repo !== null
                && self::normalizeName(substr($project->github_repo, (int) strpos($project->github_repo, '/') + 1)) === $wanted);
        }
        if ($exact->isEmpty() && mb_strlen($wanted) >= 3) {
            $exact = $projects->filter(fn (Project $project): bool => str_contains(self::normalizeName($project->name), $wanted));
        }

        $first = $exact->first();

        return $exact->count() === 1 && $first instanceof Project ? $first->id : null;
    }

    /** Lower case without spaces and punctuation: "Aqua-Tech hub" and "aquatechhub" compare equal. */
    private static function normalizeName(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    /**
     * GitHub is the source of an issue task's title and state (ADR 0017), the conversation of a reporter's task (ADR 0033);
     * only its place on the board is ours.
     */
    public static function refuseGithubTask(Task $task, string $field): void
    {
        if ($task->github_issue_number !== null) {
            throw ValidationException::withMessages([$field => __('tasks.github_managed', ['number' => $task->github_issue_number])]);
        }
        if ($task->reporter_id !== null) {
            throw ValidationException::withMessages([$field => __('tasks.report_managed')]);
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

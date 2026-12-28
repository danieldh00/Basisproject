<?php

namespace App\Domains\Project;

use Illuminate\Database\Eloquent\Builder;

/**
 * Reads tasks across the board for builders (ADR 0037): the open tasks of the projects someone may see, and one task
 * with its section and conversation. Since ADR 0057 a task and a request are the same thing: every task is listed,
 * with its TAK code and request status.
 */
final class TaskQueries
{
    /** Rows per answer; a chat client asks for small lists. */
    public const int LIST_LIMIT = 100;

    /** A long description is cut in a list; get-task gives the full text. */
    private const int PREVIEW_LENGTH = 300;

    public function __construct(private readonly ProjectWork $work, private readonly TaskComments $comments) {}

    /** The first part of a long description, for every answer with more than one task. */
    public static function preview(?string $description): ?string
    {
        return $description !== null && mb_strlen($description) > self::PREVIEW_LENGTH
            ? mb_substr($description, 0, self::PREVIEW_LENGTH).'…'
            : $description;
    }

    /**
     * Tasks of one project or of every non-archived project in $within (null = every project), in board order.
     * $status null = all open tasks. One extra row is read, so the caller can tell the list was cut off.
     *
     * @param  list<string>|null  $within
     * @return array{tasks: list<array<string, mixed>>, truncated: bool}
     */
    public function list(?string $projectId, ?array $within, ?TaskStatus $status, int $limit = self::LIST_LIMIT): array
    {
        // Archived tasks (ADR 0039) are off the board, so off this list too.
        $query = Task::query()->select(Task::COLUMNS)->whereNull('archived_at');
        if ($projectId !== null) {
            // Defence in depth: the caller resolved the project within $within already.
            $query->where('project_id', $projectId)->when($within !== null, fn (Builder $tasks) => $tasks->whereIn('project_id', $within ?? []));
        } else {
            $query->whereIn('project_id', Project::query()->select('id')->whereNull('archived_at')
                ->when($within !== null, fn (Builder $projects) => $projects->whereIn('id', $within ?? [])));
        }
        match ($status) {
            null => $query->whereNull('done_at'),
            TaskStatus::Done => $query->whereNotNull('done_at'),
            default => $query->whereNull('done_at')->where('stage', $status->value),
        };
        $status === TaskStatus::Done
            ? $query->orderByDesc('done_at')
            : $query->orderBy('project_id')->orderBy('position')->orderBy('created_at');
        $tasks = $query->limit($limit + 1)->get();
        $truncated = $tasks->count() > $limit;
        $tasks = $tasks->take($limit);

        $projectIds = [];
        $sectionIds = [];
        foreach ($tasks as $task) {
            $projectIds[$task->project_id] = true;
            if ($task->section_id !== null) {
                $sectionIds[$task->section_id] = true;
            }
        }
        $labels = $this->work->labels(array_keys($projectIds));
        $sections = $this->sectionNames(array_keys($sectionIds));

        $rows = [];
        foreach ($tasks as $task) {
            $row = $this->row($task, $labels, $sections);
            $row['description'] = self::preview($row['description']);
            $rows[] = $row;
        }

        return ['tasks' => $rows, 'truncated' => $truncated];
    }

    /**
     * One task with its project, section and conversation. Throws ModelNotFoundException for a task outside the project.
     *
     * @return array<string, mixed>
     */
    public function find(string $projectId, string $taskId): array
    {
        $task = Task::findForApi($projectId, $taskId);
        $sections = $task->section_id === null ? [] : $this->sectionNames([$task->section_id]);
        $comments = $this->comments->listOf($task->id);

        return [
            ...$this->row($task, [$projectId => $this->work->label($projectId)], $sections),
            'comments' => $comments,
            // Only the newest replies come back; say so when older ones are left out.
            'comments_truncated' => count($comments) >= TaskComments::LIST_LIMIT,
        ];
    }

    /**
     * @param  array<string, string>  $labels  project id => "PRJ-0003 Naam"
     * @param  array<string, string>  $sections  section id => name
     * @return array<string, mixed>&array{description: string|null}
     */
    private function row(Task $task, array $labels, array $sections): array
    {
        $resource = TaskResource::make($task);

        return [
            'project' => $labels[$task->project_id] ?? null,
            'code' => sprintf('TAK-%04d', $task->number),
            'request_status' => $task->status,
            ...$resource,
            'section' => $task->section_id === null ? null : ($sections[$task->section_id] ?? null),
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function sectionNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (TaskSection::query()->select(['id', 'name'])->whereIn('id', $ids)->get() as $section) {
            $names[$section->id] = $section->name;
        }

        return $names;
    }
}

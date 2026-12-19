<?php

namespace App\Domains\Project;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sections and order of a project's task list (ADR 0031): create, rename and remove sections, move a task to a
 * place (section + before which task), and the one-off conversion of title prefixes ("woning: …") into sections.
 * Every write takes the same project-row lock as ProjectWork::addTask() and GithubIssueSync, so positions,
 * limits and the sync never interleave.
 */
final class TaskOrganizer
{
    /** "woning: vezel patchen" → prefix "woning", rest "vezel patchen". Prefixes longer than this are prose. */
    private const int PREFIX_MAX = 40;

    /**
     * Adds a section at the end. Names are unique per project regardless of case.
     *
     * @return array{id: string, name: string, position: int}
     */
    public function addSection(string $projectId, string $name): array
    {
        return $this->locked($projectId, function () use ($projectId, $name): array {
            if (TaskSection::query()->where('project_id', $projectId)->count() >= TaskSection::MAX_PER_PROJECT) {
                throw ValidationException::withMessages(['name' => __('tasks.section_limit', ['max' => TaskSection::MAX_PER_PROJECT])]);
            }
            $this->refuseDuplicate($projectId, $name, null);

            return TaskSectionResource::make($this->createSection($projectId, $name));
        });
    }

    /**
     * Renames a section and/or moves it to another place (0-based index among the sections).
     *
     * @return array{id: string, name: string, position: int}
     */
    public function updateSection(string $projectId, string $sectionId, ?string $name, ?int $index): array
    {
        return $this->locked($projectId, function () use ($projectId, $sectionId, $name, $index): array {
            $section = TaskSection::findForApi($projectId, $sectionId);
            if ($name !== null) {
                $this->refuseDuplicate($projectId, $name, $section->id);
                $section->name = $name;
                $section->save();
            }
            if ($index !== null) {
                $ids = [];
                foreach (TaskSection::forProject($projectId, ['id'])->get() as $row) {
                    if ($row->id !== $section->id) {
                        $ids[] = $row->id;
                    }
                }
                array_splice($ids, max(0, min($index, count($ids))), 0, [$section->id]);
                $this->renumber('project_task_sections', $ids);
            }

            return TaskSectionResource::make(TaskSection::findForApi($projectId, $section->id));
        });
    }

    /** Removes a section; its tasks stay, without a section. */
    public function removeSection(string $projectId, string $sectionId): void
    {
        $this->locked($projectId, function () use ($projectId, $sectionId): void {
            TaskSection::findForApi($projectId, $sectionId)->delete();
        });
    }

    /**
     * Puts a task in a section (null = without section) before another task of the project, or at the end of that
     * section when $beforeId is null. Positions are one sequence over the whole project, so the list order
     * (and the prompt) stays one list.
     *
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, report_id: string|null, pr_number: int|null, pr_url: string|null, comment_count: int, archived_at: string|null, created_at: string, updated_at: string}
     */
    public function moveTask(string $projectId, string $taskId, ?string $sectionId, ?string $beforeId): array
    {
        return $this->locked($projectId, function () use ($projectId, $taskId, $sectionId, $beforeId): array {
            $task = Task::findForApi($projectId, $taskId);
            if ($sectionId !== null) {
                TaskSection::findForApi($projectId, $sectionId);
            }
            if ($beforeId !== null) {
                $before = Task::findForApi($projectId, $beforeId);
                if ($before->section_id !== $sectionId) {
                    throw ValidationException::withMessages(['before_id' => __('tasks.before_other_section')]);
                }
                if ($before->id === $task->id) {
                    // Dropped in front of itself: nothing moves.
                    return TaskResource::make($task);
                }
            }

            $ordered = Task::forProject($projectId, ['id', 'section_id'])->get()
                ->filter(fn (Task $row) => $row->id !== $task->id)->values();
            $at = $ordered->count();
            foreach ($ordered as $index => $row) {
                if ($beforeId !== null && $row->id === $beforeId) {
                    $at = $index;
                    break;
                }
                if ($beforeId === null && $row->section_id === $sectionId) {
                    // After the last task of the target section.
                    $at = $index + 1;
                }
            }
            $ids = array_values($ordered->map(fn (Task $row): string => $row->id)->all());
            array_splice($ids, $at, 0, [$task->id]);

            if ($task->section_id !== $sectionId) {
                $task->section_id = $sectionId;
                $task->save();
            }
            $this->renumber('project_tasks', $ids);

            return TaskResource::make(Task::findForApi($projectId, $task->id));
        });
    }

    /**
     * Turns "prefix: rest" titles of tasks without a section into sections (ADR 0031). Matching an existing
     * section is case-insensitive; the first spelling names a new section. GitHub tasks keep their title (GitHub
     * owns it) and so do reports (the reporter owns it, ADR 0055); both are left alone. Returns how many tasks moved and how many sections were made.
     *
     * @return array{tasks: int, sections: int}
     */
    public function sectionsFromPrefixes(string $projectId): array
    {
        return $this->locked($projectId, function () use ($projectId): array {
            $tasks = Task::forProject($projectId, ['id', 'title'])->whereNull('section_id')->whereNull('github_issue_number')->whereNull('reporter_id')->get();
            $made = 0;
            $moved = 0;
            $known = [];
            foreach ($tasks as $task) {
                $split = self::splitPrefix($task->title);
                if ($split === null) {
                    continue;
                }
                [$prefix, $rest] = $split;
                $key = mb_strtolower($prefix);
                if (! isset($known[$key])) {
                    $existing = TaskSection::idByName($projectId, $prefix);
                    if ($existing === null) {
                        if (TaskSection::query()->where('project_id', $projectId)->count() >= TaskSection::MAX_PER_PROJECT) {
                            continue;
                        }
                        $existing = $this->createSection($projectId, self::capitalise($prefix))->id;
                        $made++;
                    }
                    $known[$key] = $existing;
                }
                Task::query()->whereKey($task->id)->update(['section_id' => $known[$key], 'title' => $rest, 'updated_at' => now()]);
                $moved++;
            }

            return ['tasks' => $moved, 'sections' => $made];
        });
    }

    /**
     * Splits "woning: vezel patchen" into ["woning", "vezel patchen"], or null when the title has no prefix.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function splitPrefix(string $title): ?array
    {
        if (preg_match('/^\s*([^:\n]{1,'.self::PREFIX_MAX.'}?)\s*:\s*(\S.*)$/su', $title, $match) !== 1) {
            return null;
        }
        $prefix = trim($match[1]);
        // "http://…", "10:30 overleg", "overleg om 14:30" (a clock time) and " : x" (only spaces) are not prefixes.
        $clockTime = preg_match('/\d$/', $prefix) === 1 && preg_match('/^\d/', $match[2]) === 1;
        if ($prefix === '' || $clockTime || preg_match('/^\d+$/', $prefix) === 1 || str_starts_with($match[2], '//')) {
            return null;
        }

        return [$prefix, trim($match[2])];
    }

    private static function capitalise(string $name): string
    {
        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    private function createSection(string $projectId, string $name): TaskSection
    {
        $max = TaskSection::query()->where('project_id', $projectId)->max('position');
        $section = new TaskSection(['name' => $name]);
        $section->project_id = $projectId;
        $section->position = is_numeric($max) ? (int) $max + 1 : 0;
        $section->save();

        return $section;
    }

    private function refuseDuplicate(string $projectId, string $name, ?string $exceptId): void
    {
        $existing = TaskSection::idByName($projectId, $name);
        if ($existing !== null && $existing !== $exceptId) {
            throw ValidationException::withMessages(['name' => __('tasks.section_exists')]);
        }
    }

    /**
     * Gives the rows positions 0..n-1 in the given order, in one statement.
     *
     * @param  'project_tasks'|'project_task_sections'  $table
     * @param  list<string>  $ids
     */
    private function renumber(string $table, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $literal = '{'.implode(',', $ids).'}';
        DB::update(
            "UPDATE {$table} AS t SET position = o.ordinality - 1 FROM unnest(?::uuid[]) WITH ORDINALITY AS o(id, ordinality) WHERE t.id = o.id AND t.position <> o.ordinality - 1",
            [$literal],
        );
    }

    /**
     * Runs the work in a transaction holding the project-row lock.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function locked(string $projectId, callable $work): mixed
    {
        return DB::transaction(function () use ($projectId, $work): mixed {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');

            return $work();
        });
    }
}

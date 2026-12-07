<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagLinks;
use App\Support\TextMatch;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searches projects and tasks for the global search (ADR 0024). Other domains use this service, never the
 * Project or Task models. Each method fetches one row more than asked, so the caller knows there is more.
 */
final class ProjectSearch
{
    /** "PRJ-12", "prj12" or "PRJ-0012": a project code. */
    private const string CODE_PATTERN = '/^prj-?0*(\d{1,9})$/i';

    /**
     * Projects whose code, name or description matches the term (or all, with an empty term), that carry all
     * of the tags. Archived projects only with $includeArchived.
     *
     * @param  list<string>  $tags
     * @return list<array{id: string, code: string, name: string, status: string, archived: bool, tags: list<array{id: string, name: string, color: string}>}>
     */
    public function projects(string $term, array $tags, bool $includeArchived, int $limit): array
    {
        $query = Project::query()->select(['id', 'number', 'name', 'status', 'archived_at']);
        $this->scope($query, $tags, $includeArchived);

        if ($term !== '') {
            $number = preg_match(self::CODE_PATTERN, $term, $match) === 1 ? (int) $match[1] : null;
            $query->where(function (Builder $inner) use ($term, $number): void {
                TextMatch::where($inner->getQuery(), ['name', 'description'], $term);
                if ($number !== null) {
                    $inner->orWhere('number', $number);
                }
            });
            if ($number !== null) {
                $query->orderByRaw('number = ? desc', [$number]);
            }
            TextMatch::orderBy($query->getQuery(), 'name', $term);
        }
        $rows = Project::inBoardOrder($query)->limit($limit + 1)->get();
        $tagsById = TagLinks::forProjects(array_map(fn (Project $project): string => $project->id, array_values($rows->all())));

        return array_values($rows->map(fn (Project $project): array => [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'status' => $project->status->value,
            'archived' => $project->archived_at !== null,
            'tags' => $tagsById[$project->id] ?? [],
        ])->all());
    }

    /**
     * Tasks whose title matches the term, of projects that carry all of the tags. Tasks of archived projects
     * only with $includeArchived. Open tasks first.
     *
     * @param  list<string>  $tags
     * @return list<array{id: string, title: string, done: bool, project: array{id: string, code: string, name: string}}>
     */
    public function tasks(string $term, array $tags, bool $includeArchived, int $limit): array
    {
        $projects = Project::query()->select('id');
        $this->scope($projects, $tags, $includeArchived);

        $query = Task::query()->select(['id', 'project_id', 'title', 'done_at'])->whereIn('project_id', $projects->getQuery());
        if ($term !== '') {
            TextMatch::where($query->getQuery(), ['title'], $term);
        }
        $query->orderByRaw('done_at is not null');
        if ($term !== '') {
            TextMatch::orderBy($query->getQuery(), 'title', $term);
        }
        $rows = $query->orderByDesc('updated_at')->limit($limit + 1)->get();
        $summaries = ProjectLinks::summaries(array_map(fn (Task $task): string => $task->project_id, array_values($rows->all())));

        // Projects are archived, not deleted, but skip a task whose project is gone rather than fail.
        return array_values($rows->filter(fn (Task $task): bool => isset($summaries[$task->project_id]))->map(fn (Task $task): array => [
            'id' => $task->id,
            'title' => $task->title,
            'done' => $task->done_at !== null,
            'project' => $summaries[$task->project_id],
        ])->all());
    }

    /**
     * @param  Builder<Project>  $query
     * @param  list<string>  $tags
     */
    private function scope(Builder $query, array $tags, bool $includeArchived): void
    {
        $query->when(! $includeArchived, fn (Builder $inner) => $inner->whereNull('archived_at'))
            ->when($tags !== [], fn (Builder $inner) => $inner->whereIn('id', TagLinks::projectIdsWithAll($tags)));
    }
}

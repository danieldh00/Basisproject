<?php

namespace App\Domains\Project;

/**
 * The service other domains use to create or show projects (backend/CLAUDE.md: no direct use of the
 * Project model across domains). Ideas use it to convert into a project and to show the linked project.
 */
final class ProjectLinks
{
    /** Creates a planned project with normal priority and returns its id. Joins a surrounding transaction. */
    public static function create(string $name, ?string $description): string
    {
        return Project::query()->create(['name' => $name, 'description' => $description])->id;
    }

    /**
     * Id, code and name per project id, in one query for any number of ids (no N+1). Unknown ids are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, code: string, name: string}>
     */
    public static function summaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $summaries = [];
        foreach (Project::query()->select(['id', 'number', 'name'])->whereIn('id', array_values(array_unique($ids)))->get() as $project) {
            $summaries[$project->id] = ['id' => $project->id, 'code' => $project->code, 'name' => $project->name];
        }

        return $summaries;
    }
}

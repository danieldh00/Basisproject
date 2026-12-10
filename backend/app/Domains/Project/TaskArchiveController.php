<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * The archive of a project's task board (ADR 0039): list, archive one done task, put one back, archive all done.
 * Owner only (not in RestrictMembers::ALLOWED); both ids are UUIDs, checked by the routes.
 */
final class TaskArchiveController
{
    public function __construct(private readonly TaskArchive $archive) {}

    public function index(string $project): JsonResponse
    {
        return new JsonResponse(['data' => $this->archive->list(Project::findKeyForApi($project))]);
    }

    public function store(string $project, string $task): JsonResponse
    {
        return new JsonResponse(['data' => TaskResource::make($this->archive->archive(Project::findKeyForApi($project), $task))]);
    }

    public function destroy(string $project, string $task): JsonResponse
    {
        return new JsonResponse(['data' => TaskResource::make($this->archive->restore(Project::findKeyForApi($project), $task))]);
    }

    public function archiveDone(string $project): JsonResponse
    {
        return new JsonResponse(['data' => ['archived' => $this->archive->archiveDone(Project::findKeyForApi($project))]]);
    }
}

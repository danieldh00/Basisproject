<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Task sections of a project (ADR 0029): add, rename/move, remove. Removing keeps the tasks, without a section.
 */
final class TaskSectionController
{
    public function store(TaskSectionRequest $request, string $project, TaskOrganizer $organizer): JsonResponse
    {
        $section = $organizer->addSection(Project::findKeyForApi($project), $request->string('name')->trim()->value());

        return new JsonResponse(['data' => $section], 201);
    }

    public function update(TaskSectionRequest $request, string $project, string $section, TaskOrganizer $organizer): JsonResponse
    {
        $updated = $organizer->updateSection(
            Project::findKeyForApi($project),
            $section,
            $request->has('name') ? $request->string('name')->trim()->value() : null,
            $request->has('position') ? $request->integer('position') : null,
        );

        return new JsonResponse(['data' => $updated]);
    }

    public function destroy(string $project, string $section, TaskOrganizer $organizer): Response
    {
        $organizer->removeSection(Project::findKeyForApi($project), $section);

        return response()->noContent();
    }

    /** One-off conversion of "prefix: rest" titles into sections. */
    public function fromPrefixes(string $project, TaskOrganizer $organizer): JsonResponse
    {
        return new JsonResponse(['data' => $organizer->sectionsFromPrefixes(Project::findKeyForApi($project))]);
    }
}

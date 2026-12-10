<?php

namespace App\Domains\Project;

/**
 * The API shape of a task section. Explicit fields only.
 */
final class TaskSectionResource
{
    /**
     * @return array{id: string, name: string, position: int}
     */
    public static function make(TaskSection $section): array
    {
        return [
            'id' => $section->id,
            'name' => $section->name,
            'position' => $section->position,
        ];
    }
}

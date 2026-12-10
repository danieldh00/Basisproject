<?php

namespace App\Domains\Project;

use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The conversation of a task in the SPA (ADR 0037): the owner reads what a builder asked and answers. Owner only
 * (RestrictMembers): these routes are not in the member list.
 */
final class TaskCommentController
{
    public function __construct(private readonly TaskComments $comments) {}

    public function index(string $project, string $task): JsonResponse
    {
        return new JsonResponse(['data' => $this->comments->list(Project::findKeyForApi($project), $task)]);
    }

    public function store(StoreTaskCommentRequest $request, string $project, string $task): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $comment = $this->comments->add(Project::findKeyForApi($project), $task, $user->id, $request->string('body')->trim()->value(), 'dashboard');

        return new JsonResponse(['data' => $comment], 201);
    }
}

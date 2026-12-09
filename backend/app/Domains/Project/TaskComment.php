<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line in the conversation of a task (ADR 0037): a builder's question or update, the owner's answer. Never edited.
 *
 * @property string $id
 * @property string $task_id
 * @property string|null $user_id
 * @property string $body
 * @property string $via mcp (a Claude through the AI connection) or dashboard
 * @property CarbonImmutable $created_at
 */
final class TaskComment extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    public const array COLUMNS = ['id', 'task_id', 'user_id', 'body', 'via', 'created_at'];

    public const int MAX_LENGTH = 5000;

    /** A cap per task: a runaway loop cannot fill the database. */
    public const int MAX_PER_TASK = 300;

    protected $table = 'project_task_comments';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}

<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A named group in a project's task list (ADR 0029), such as "Woning" or "Meterkast schuur".
 *
 * @property string $id
 * @property string $project_id
 * @property string $name
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class TaskSection extends Model
{
    use HasUuids;

    protected $table = 'project_task_sections';

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'project_id', 'name', 'position', 'created_at', 'updated_at'];

    /** Far more than a task list needs; keeps the board and the prompt bounded. */
    public const int MAX_PER_PROJECT = 50;

    /** @var list<string> */
    protected $fillable = ['name', 'position'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The sections of one project in list order.
     *
     * @param  list<string>  $columns  only the columns the caller needs (default: the API columns)
     * @return Builder<self>
     */
    public static function forProject(string $projectId, array $columns = self::COLUMNS): Builder
    {
        return self::query()->select($columns)->where('project_id', $projectId)->orderBy('position')->orderBy('created_at');
    }

    /** Loads one section of the given project, or throws ModelNotFoundException (404). */
    public static function findForApi(string $projectId, string $id): self
    {
        return self::query()->select(self::COLUMNS)->where('project_id', $projectId)->findOrFail($id);
    }

    /** The id of the section with this name in the project (case-insensitive), or null. */
    public static function idByName(string $projectId, string $name): ?string
    {
        $id = self::query()->where('project_id', $projectId)->whereRaw('lower(name) = lower(?)', [$name])->value('id');

        return is_string($id) ? $id : null;
    }
}

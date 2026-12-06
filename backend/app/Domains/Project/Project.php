<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the owner actively works on (P1, ADR 0014).
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string|null $description
 * @property ProjectStatus $status
 * @property ProjectPriority $priority
 * @property int $progress
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read string $code
 */
final class Project extends Model
{
    use HasUuids;

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'number', 'name', 'description', 'status', 'priority', 'progress', 'archived_at', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'status', 'priority', 'progress'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => ProjectStatus::class,
            'priority' => ProjectPriority::class,
            'progress' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function getCodeAttribute(): string
    {
        return sprintf('PRJ-%04d', $this->number);
    }

    /**
     * Board order, the one source for every project list: high priority first, then most recently changed.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function inBoardOrder(Builder $query): Builder
    {
        [$prioritySql, $priorityBindings] = ProjectPriority::orderBySql();

        return $query->orderByRaw($prioritySql, $priorityBindings)->orderByDesc('updated_at')->orderBy('number');
    }

    /** Loads one project with the API columns, or throws ModelNotFoundException (404). */
    public static function findForApi(string $id): self
    {
        return self::query()->select(self::COLUMNS)->findOrFail($id);
    }
}

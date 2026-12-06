<?php

namespace App\Domains\Idea;

use App\Domains\Project\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A loose thought or opportunity that is not a project yet (P2, ADR 0015). Can be converted into a project.
 *
 * @property string $id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property IdeaStatus $status
 * @property string|null $project_id
 * @property CarbonImmutable|null $converted_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read string $code
 * @property-read Project|null $project
 */
final class Idea extends Model
{
    use HasUuids;

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'number', 'title', 'description', 'status', 'project_id', 'converted_at', 'archived_at', 'created_at', 'updated_at'];

    /** The project fields shown with a converted idea. */
    public const string PROJECT_COLUMNS = 'project:id,number,name';

    /** @var list<string> */
    protected $fillable = ['title', 'description', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => IdeaStatus::class,
            'converted_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function getCodeAttribute(): string
    {
        return sprintf('IDE-%04d', $this->number);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The API columns plus the linked project, in one extra query for any number of ideas (no N+1).
     *
     * @return Builder<self>
     */
    public static function queryForApi(): Builder
    {
        return self::query()->select(self::COLUMNS)->with(self::PROJECT_COLUMNS);
    }

    /** Loads one idea for the API, or throws ModelNotFoundException (404). */
    public static function findForApi(string $id): self
    {
        return self::queryForApi()->findOrFail($id);
    }
}

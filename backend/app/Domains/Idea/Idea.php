<?php

namespace App\Domains\Idea;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
 */
final class Idea extends Model
{
    use HasUuids;

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'number', 'title', 'description', 'status', 'project_id', 'converted_at', 'archived_at', 'created_at', 'updated_at'];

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
     * The API columns. The linked project comes from ProjectLinks (IdeaResource), not from a relation.
     *
     * @return Builder<self>
     */
    public static function queryForApi(): Builder
    {
        return self::query()->select(self::COLUMNS);
    }

    /** Loads one idea for the API, or throws ModelNotFoundException (404). */
    public static function findForApi(string $id): self
    {
        return self::queryForApi()->findOrFail($id);
    }
}

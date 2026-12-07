<?php

namespace App\Domains\Tag;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A label on projects and ideas (ADR 0024). Made on first use; deleting it only removes the links.
 *
 * @property string $id
 * @property string $name
 * @property TagColor $color
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Tag extends Model
{
    use HasUuids;

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'name', 'color', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['name', 'color'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color' => TagColor::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

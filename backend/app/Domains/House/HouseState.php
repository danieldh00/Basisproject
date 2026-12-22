<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Last known value of one Home Assistant entity (ADR 0077).
 *
 * @property string $id
 * @property string $entity_id
 * @property string $name
 * @property string $state
 * @property string|null $unit
 * @property CarbonImmutable $changed_at
 * @property CarbonImmutable $seen_at
 */
final class HouseState extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['entity_id', 'name', 'state', 'unit', 'changed_at', 'seen_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['changed_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime'];
    }
}

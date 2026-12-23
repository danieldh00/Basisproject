<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One part of the lifelike room (ADR 0092), encrypted with APP_KEY.
 *
 * @property string $id
 * @property string $revision
 * @property string $part
 * @property int $bytes
 * @property string $content
 * @property CarbonImmutable|null $created_at
 */
final class HouseRoomFile extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['revision', 'part', 'bytes', 'content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['bytes' => 'integer', 'content' => 'encrypted', 'created_at' => 'immutable_datetime'];
    }
}

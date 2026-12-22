<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The house file behind the 3D house (ADR 0078), at most one: measurements only, encrypted with APP_KEY.
 *
 * @property string $id
 * @property array<string, mixed> $content
 * @property CarbonImmutable|null $created_at
 */
final class HouseModel extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['content' => 'encrypted:array', 'created_at' => 'immutable_datetime'];
    }
}

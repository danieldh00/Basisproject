<?php

namespace App\Domains\House;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Where the owner put one device or power stream (ADR 0081), next to the house file and stronger than it. One row per
 * item, so two screens that each move something do not undo each other.
 *
 * @property string $id
 * @property string $item
 * @property array<string, mixed> $content
 */
final class HousePlacing extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['item', 'content'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['content' => 'encrypted:array'];
    }

    /**
     * @return array<string, array<string, mixed>> by item
     */
    public static function layout(): array
    {
        return self::query()->select(['id', 'item', 'content'])->get()->mapWithKeys(static fn (self $placing): array => [$placing->item => $placing->content])->all();
    }
}

<?php

namespace App\Domains\Lists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A list (ADR 0073). Owned by one account, shared per list through `list_members`.
 *
 * @property string $id
 * @property string $owner_id
 * @property string $name
 * @property int $position
 * @property bool $templates_enabled
 * @property bool $stores_enabled
 * @property string|null $ha_entity_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class TodoList extends Model
{
    use HasUuids;

    protected $table = 'lists';

    public const array COLUMNS = ['id', 'owner_id', 'name', 'position', 'templates_enabled', 'stores_enabled', 'ha_entity_id', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['id', 'owner_id', 'name', 'position', 'templates_enabled', 'stores_enabled', 'ha_entity_id'];

    protected static function booted(): void
    {
        self::created(static fn (TodoList $list) => app(DefaultSharing::class)->applyTo($list));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'templates_enabled' => 'boolean', 'stores_enabled' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}

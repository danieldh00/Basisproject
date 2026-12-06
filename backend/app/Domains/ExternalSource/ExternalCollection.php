<?php

namespace App\Domains\ExternalSource;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One collection of a source as /meta describes it. `meta` holds the normalized description (MetaParser).
 *
 * @property string $id
 * @property string $source_id
 * @property string $name
 * @property string $label
 * @property array{name: string, label: string, writable: bool, creatable: bool, deletable: bool, titleField: string|null, count: int|null, fields: list<array<string, mixed>>} $meta
 * @property string $contract_version
 * @property int|null $cursor_since highest updatedAt seen (epoch ms)
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $removed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ExternalCollection extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'source_id', 'name', 'label', 'meta', 'contract_version', 'cursor_since', 'synced_at', 'removed_at', 'created_at', 'updated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'cursor_since' => 'integer',
            'synced_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fields(): array
    {
        return $this->meta['fields'];
    }

    /**
     * @return list<string>
     */
    public function fieldNames(): array
    {
        return array_map(fn (array $field): string => is_string($field['name'] ?? null) ? $field['name'] : '', $this->fields());
    }

    /** The active collection $name of $sourceId, or ModelNotFoundException (404). */
    public static function findActive(string $sourceId, string $name): self
    {
        return self::query()->select(self::COLUMNS)
            ->where('source_id', $sourceId)->where('name', $name)->whereNull('removed_at')
            ->firstOrFail();
    }
}

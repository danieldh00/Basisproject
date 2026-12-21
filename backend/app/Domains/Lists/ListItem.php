<?php

namespace App\Domains\Lists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line on a list (ADR 0073). The id comes from the phone, so an offline queue can send it later.
 *
 * @property string $id
 * @property string $list_id
 * @property string $name
 * @property string $note
 * @property string|null $store_name
 * @property string|null $product_id
 * @property string $status open|done
 * @property float $position
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $completed_at
 * @property string|null $source
 * @property int $version
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ListItem extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'list_id', 'name', 'note', 'store_name', 'product_id', 'status', 'position', 'due_date', 'completed_at', 'source', 'version', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['id', 'list_id', 'name', 'note', 'store_name', 'product_id', 'status', 'position', 'due_date', 'completed_at', 'source', 'version'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'float', 'version' => 'integer', 'due_date' => 'immutable_date', 'completed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}

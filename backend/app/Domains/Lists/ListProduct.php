<?php

namespace App\Domains\Lists;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A product the list knows (ADR 0073): fixed name, other names for it, the shop it is bought in and the pack size.
 * Begins as a shop memory ("Melk" -> a supermarket) and grows aliases when the same product is typed differently.
 *
 * @property string $id
 * @property string $list_id
 * @property string $name
 * @property string $name_key
 * @property string|null $store_name
 * @property array{quantity: float|int, unit: string}|null $pack
 */
final class ListProduct extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'list_id', 'name', 'name_key', 'store_name', 'pack'];

    /** @var list<string> */
    protected $fillable = ['list_id', 'name', 'name_key', 'store_name', 'pack'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pack' => 'array'];
    }
}

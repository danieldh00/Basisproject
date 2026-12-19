<?php

namespace App\Domains\Recipe;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One ingredient line (ADR 0054). `scales` is false for things that do not grow with the amount (a splash of vinegar,
 * the charcoal for the kamado). A line without quantity ("salt to taste") never scales.
 *
 * @property string $id
 * @property string $recipe_id
 * @property int $position
 * @property string $name
 * @property string|null $quantity decimal as string
 * @property string|null $unit
 * @property bool $scales
 * @property int|null $step_position
 * @property string|null $note
 */
final class RecipeIngredient extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'recipe_id', 'position', 'name', 'quantity', 'unit', 'scales', 'note', 'step_position'];

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['position', 'name', 'quantity', 'unit', 'scales', 'note', 'step_position'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'scales' => 'boolean', 'step_position' => 'integer'];
    }
}

<?php

namespace App\Domains\Recipe;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the cook view (ADR 0054): text, an optional timer, heat level or temperature, a "ready when" cue and an
 * illustration drawn as SVG (always sanitized by SvgSanitizer before it is stored).
 *
 * @property string $id
 * @property string $recipe_id
 * @property int $position
 * @property string $body
 * @property int|null $timer_seconds
 * @property bool $timer_scales
 * @property int|null $heat_level 1 to 9
 * @property int|null $temperature_c
 * @property string|null $done_when
 * @property string|null $illustration_svg
 */
final class RecipeStep extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'recipe_id', 'position', 'body', 'timer_seconds', 'timer_scales', 'heat_level', 'temperature_c', 'done_when', 'illustration_svg'];

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['position', 'body', 'timer_seconds', 'timer_scales', 'heat_level', 'temperature_c', 'done_when', 'illustration_svg'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'timer_seconds' => 'integer', 'timer_scales' => 'boolean', 'heat_level' => 'integer', 'temperature_c' => 'integer'];
    }
}

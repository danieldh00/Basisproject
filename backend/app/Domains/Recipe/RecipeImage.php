<?php

namespace App\Domains\Recipe;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The stored photo of a recipe (ADR 0061): one clean, re-encoded copy per recipe, base64 in `content`.
 *
 * @property string $recipe_id
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size
 * @property string $content
 * @property string $source_url
 * @property CarbonImmutable $created_at
 */
final class RecipeImage extends Model
{
    public const array META_COLUMNS = ['recipe_id', 'mime', 'width', 'height', 'size', 'source_url', 'created_at'];

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'recipe_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['recipe_id', 'mime', 'width', 'height', 'size', 'content', 'source_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'size' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}

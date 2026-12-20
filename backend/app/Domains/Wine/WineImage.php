<?php

namespace App\Domains\Wine;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The stored bottle photo of a wine (ADR 0067): one clean, re-encoded copy per wine, base64 in `content`.
 *
 * @property string $wine_id
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size
 * @property string $content
 * @property string $source_url
 * @property CarbonImmutable $created_at
 */
final class WineImage extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'wine_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['wine_id', 'mime', 'width', 'height', 'size', 'content', 'source_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'size' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}

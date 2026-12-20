<?php

namespace App\Domains\Wine;

use App\Support\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A wine in the cellar (ADR 0066). The taste profile (body, acidity, tannin, sweetness, oak, fruit on a scale of 1 to 5)
 * is filled by Claude from sources on the internet; the verdict is the owner's own.
 *
 * @property string $id
 * @property string $user_id the account this wine belongs to (ADR 0069)
 * @property string $name
 * @property string|null $producer
 * @property int|null $vintage
 * @property WineKind $kind
 * @property list<string> $grapes
 * @property string|null $region
 * @property string|null $country
 * @property int|null $alcohol_tenths
 * @property int $bottles
 * @property string|null $location
 * @property int|null $drink_from
 * @property int|null $drink_until
 * @property int|null $serving_temp_c
 * @property int|null $price_cents
 * @property int|null $body
 * @property int|null $acidity
 * @property int|null $tannin
 * @property int|null $sweetness
 * @property int|null $oak
 * @property int|null $fruit
 * @property list<string> $aromas
 * @property string|null $pairs_with
 * @property string|null $tasting_notes
 * @property string|null $notes
 * @property list<string> $sources
 * @property list<string> $estimated
 * @property Verdict|null $verdict
 * @property bool|null $would_rebuy
 * @property list<string> $impressions
 * @property CarbonImmutable|null $rated_at
 * @property string|null $image_url
 * @property string|null $image_error
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Wine extends Model
{
    use HasUuids;
    use OwnedByUser;

    /** The fields that Claude and the app may write. */
    public const array FILLABLE = [
        'name', 'producer', 'vintage', 'kind', 'grapes', 'region', 'country', 'alcohol_tenths', 'bottles', 'location',
        'drink_from', 'drink_until', 'serving_temp_c', 'price_cents', 'body', 'acidity', 'tannin', 'sweetness', 'oak', 'fruit',
        'aromas', 'pairs_with', 'tasting_notes', 'notes', 'sources', 'estimated', 'verdict', 'would_rebuy', 'impressions', 'rated_at', 'image_url', 'image_error',
    ];

    public const array COLUMNS = ['id', ...self::FILLABLE, 'archived_at', 'created_at', 'updated_at'];

    /** A phone screen and a chat client both want small lists. */
    public const int LIMIT = 500;

    /** @var list<string> */
    protected $fillable = ['user_id', ...self::FILLABLE];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => WineKind::class,
            'verdict' => Verdict::class,
            'grapes' => 'array',
            'aromas' => 'array',
            'sources' => 'array',
            'estimated' => 'array',
            'impressions' => 'array',
            'would_rebuy' => 'boolean',
            'rated_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return Builder<self> */
    public static function queryForApi(): Builder
    {
        return self::query()->select(self::COLUMNS)->withExists(['image as has_image' => static fn (Builder $query) => $query->whereColumn('wine_images.source_url', 'wines.image_url')]);
    }

    /** @return HasOne<WineImage, $this> */
    public function image(): HasOne
    {
        return $this->hasOne(WineImage::class, 'wine_id');
    }

    /** The taste profile as numbers, or null when Claude has not filled in anything yet. */
    public function profile(): ?WineProfile
    {
        $profile = new WineProfile($this->body, $this->acidity, $this->tannin, $this->sweetness, $this->oak, $this->fruit);

        return $profile->isEmpty() ? null : $profile;
    }
}

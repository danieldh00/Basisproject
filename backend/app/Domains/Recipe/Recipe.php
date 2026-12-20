<?php

namespace App\Domains\Recipe;

use App\Support\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A recipe for one cooking device (ADR 0054). Quantities scale on one number: the servings, or the weight in grams of
 * the main ingredient (`scale_by`), so the PWA can recompute every ingredient and timer from it.
 *
 * @property string $id
 * @property string $user_id the account this recipe belongs to (ADR 0069)
 * @property Appliance $appliance
 * @property string $title
 * @property string|null $summary
 * @property HeatSource|null $heat_source
 * @property string $scale_by servings|weight
 * @property int $scale_amount servings, or grams of the main ingredient
 * @property string|null $scale_label name of the main ingredient when scaling by weight
 * @property int|null $total_minutes
 * @property int|null $temperature_c
 * @property string|null $notes
 * @property string|null $image_url the link Claude sent for the photo (ADR 0061)
 * @property string|null $image_error why the last download failed
 * @property array<mixed>|null $pairing what the dish asks of a wine (ADR 0066)
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Recipe extends Model
{
    use HasUuids;
    use OwnedByUser;

    public const array COLUMNS = ['id', 'appliance', 'title', 'summary', 'heat_source', 'scale_by', 'scale_amount', 'scale_label', 'total_minutes', 'temperature_c', 'notes', 'image_url', 'image_error', 'pairing', 'archived_at', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['user_id', 'appliance', 'title', 'summary', 'heat_source', 'scale_by', 'scale_amount', 'scale_label', 'total_minutes', 'temperature_c', 'notes', 'image_url', 'image_error', 'pairing'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appliance' => Appliance::class,
            'heat_source' => HeatSource::class,
            'scale_amount' => 'integer',
            'total_minutes' => 'integer',
            'temperature_c' => 'integer',
            'pairing' => 'array',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** What the dish asks of a wine, or null while Claude has not described it. */
    public function pairingProfile(): ?RecipePairing
    {
        return RecipePairing::fromArray($this->pairing);
    }

    /** @return HasMany<RecipeIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    /** @return HasOne<RecipeImage, $this> */
    public function image(): HasOne
    {
        return $this->hasOne(RecipeImage::class);
    }

    /** @return HasMany<RecipeStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(RecipeStep::class);
    }

    /** @return Builder<self> */
    public static function queryForApi(): Builder
    {
        return self::query()->select(self::COLUMNS)->withExists(['image as has_image' => static fn (Builder $query) => $query->whereColumn('recipe_images.source_url', 'recipes.image_url')]);
    }

    /** One recipe with ingredients and steps, or ModelNotFoundException (404). */
    public static function findDetailed(string $id): self
    {
        return self::queryForApi()->with([
            'ingredients' => fn ($query) => $query->select(RecipeIngredient::COLUMNS)->orderBy('position'),
            'steps' => fn ($query) => $query->select(RecipeStep::COLUMNS)->orderBy('position'),
        ])->findOrFail($id);
    }
}

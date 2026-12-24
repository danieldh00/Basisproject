<?php

namespace App\Domains\House;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Reads and replaces the one house file (ADR 0078), for the settings page and for the owner's own Claude (ADR 0081).
 */
final class HouseFile
{
    /**
     * The outline of a house file under the key `model`; the page checks every field with its own schema.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'model' => ['bail', 'required', 'array:version,name,estimates,colours,levels,places,unmeasured,routes,curtains,roof,flatRoofs,outside', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen((string) json_encode($value)) > PlainData::MAX_BYTES || ! PlainData::check($value)) {
                    $fail(__('house.model'));
                }
            }],
            'model.version' => ['required', 'integer', 'in:1'],
            'model.name' => ['required', 'string', 'max:60'],
            'model.levels' => ['required', 'list', 'min:1', 'max:6'],
            'model.levels.*' => ['array'],
            'model.outside' => ['required', 'array'],
        ];
    }

    /**
     * Runs $work while no other change of the house file can run: whoever reads the file to change it does both in here,
     * so a change made in between is never lost. Give the work back what it returns.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function exclusively(Closure $work): mixed
    {
        return DB::transaction(static function () use ($work): mixed {
            // The row itself is replaced, so it cannot carry the lock.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('house_models'))");

            return $work();
        });
    }

    public function current(): ?HouseModel
    {
        return HouseModel::query()->select(['id', 'content', 'created_at'])->first();
    }

    /**
     * What the owner moved in the edit mode, next to the file and stronger than it.
     *
     * @return array<string, array<string, mixed>> by item
     */
    public function layout(): array
    {
        return HousePlacing::layout();
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public function replace(array $content): HouseModel
    {
        return $this->exclusively(static function () use ($content): HouseModel {
            HouseModel::query()->delete();

            return HouseModel::query()->create(['content' => $content]);
        });
    }

    public function remove(): void
    {
        $this->exclusively(static fn () => HouseModel::query()->delete());
    }
}

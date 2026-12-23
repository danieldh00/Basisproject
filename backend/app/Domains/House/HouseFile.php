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

    public function current(): ?HouseModel
    {
        return HouseModel::query()->select(['id', 'content', 'created_at'])->first();
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public function replace(array $content): HouseModel
    {
        return DB::transaction(function () use ($content): HouseModel {
            HouseModel::query()->delete();

            return HouseModel::query()->create(['content' => $content]);
        });
    }
}

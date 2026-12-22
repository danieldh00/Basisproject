<?php

namespace App\Domains\House\Http;

use App\Domains\House\PlainData;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A house file (ADR 0078). The page checks every field with its own schema before it sends and again before it draws;
 * here the outline is checked, and that the rest is nothing but short texts, booleans and numbers in metres.
 */
final class StoreHouseModelRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'model' => ['bail', 'required', 'array:version,name,estimates,colours,levels,places,unmeasured,extras,roof,flatRoofs,outside', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen((string) $this->getContent()) > PlainData::MAX_BYTES || ! PlainData::check($value)) {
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
     * @return array<string, mixed>
     */
    public function house(): array
    {
        $model = [];
        foreach ($this->array('model') as $key => $value) {
            $model[(string) $key] = $value;
        }

        return $model;
    }
}

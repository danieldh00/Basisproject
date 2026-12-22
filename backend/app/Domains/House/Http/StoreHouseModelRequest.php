<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseFile;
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
        return HouseFile::rules();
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

<?php

namespace App\Domains\House\Http;

use Illuminate\Foundation\Http\FormRequest;

/** Where one device or stream belongs (ADR 0081). Nothing at all means: back to the spot it gets by itself. */
final class StoreHousePlacingRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $metres = ['required', 'numeric', 'between:-200,200'];

        return [
            'spot' => ['sometimes', 'array:level,room,at,turn'],
            'spot.level' => ['required_with:spot', 'string', 'regex:/\A[a-z0-9-]{1,40}\z/'],
            'spot.room' => ['sometimes', 'string', 'regex:/\A[a-z0-9-]{1,40}\z/'],
            'spot.at' => ['required_with:spot', 'list', 'size:3'],
            'spot.at.*' => $metres,
            'spot.turn' => ['required_with:spot', 'numeric', 'between:-360,360'],
            'hidden' => ['sometimes', 'boolean:strict'],
            // An automation or script the owner wants on the page.
            'shown' => ['sometimes', 'boolean:strict'],
            'route' => ['sometimes', 'list', 'min:1', 'max:16'],
            'route.*' => ['list', 'size:3'],
            'route.*.*' => $metres,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function placing(): array
    {
        $placing = [];
        foreach (['spot', 'hidden', 'shown', 'route'] as $key) {
            $value = $this->validated($key);
            if ($value !== null && $value !== false) {
                $placing[$key] = $value;
            }
        }

        return $placing;
    }
}

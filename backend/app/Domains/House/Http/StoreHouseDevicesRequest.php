<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseDevices;
use App\Domains\House\PlainData;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A device file (ADR 0079). Same split as the house file: the page checks every field with its own schema, here the
 * outline is checked, and that an entity is one of the kinds this page may read.
 */
final class StoreHouseDevicesRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $entity = 'regex:'.HouseDevices::ENTITY;

        return [
            'devices' => ['bail', 'required', 'array:version,energy,weather,persons,devices,furniture', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen((string) $this->getContent()) > PlainData::MAX_BYTES || ! PlainData::check($value)) {
                    $fail(__('house.devices'));
                }
            }],
            'devices.version' => ['required', 'integer', 'in:1'],
            'devices.energy' => ['nullable', 'array'],
            'devices.weather' => ['nullable', 'array'],
            'devices.persons' => ['nullable', 'list', 'max:10'],
            'devices.devices' => ['required', 'list', 'max:150'],
            'devices.devices.*' => ['array'],
            'devices.devices.*.id' => ['required', 'string', 'distinct', 'regex:/\A[a-z0-9-]{1,40}\z/'],
            'devices.devices.*.entities' => ['required', 'array', 'max:20'],
            'devices.devices.*.entities.*' => ['string', $entity],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function devices(): array
    {
        $file = [];
        foreach ($this->array('devices') as $key => $value) {
            $file[(string) $key] = $value;
        }

        return $file;
    }
}

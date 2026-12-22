<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseControl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One tap on a control (ADR 0081). Whether this device may do it is decided by HouseControl. */
final class StoreHouseCommandRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'device' => ['required', 'string', 'regex:/\A[a-z0-9-]{1,40}\z/'],
            'action' => ['required', 'string', Rule::in(HouseControl::ACTIONS)],
            'value' => ['present', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_scalar($value) && ! (is_array($value) && count($value) === 3)) {
                    $fail(__('house.command'));
                }
            }],
            'confirmed' => ['sometimes', 'boolean:strict'],
        ];
    }
}

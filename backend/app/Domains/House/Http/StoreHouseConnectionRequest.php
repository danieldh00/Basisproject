<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\Monitor\MonitorUrl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Address, sensor and token of Home Assistant (ADR 0077). The address is an https origin without a path: it is also
 * the frame-ancestors value. The token may stay empty only while the address stays the same, so a stored token is
 * never sent to another host.
 */
final class StoreHouseConnectionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'base_url' => ['required', 'string', 'max:200', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || preg_match('/\Ahttps:\/\/[a-z0-9.-]+(:[0-9]{1,5})?\z/', $value) !== 1 || ! MonitorUrl::acceptable($value)) {
                    $fail(__('house.base_url'));
                }
            }],
            'entity_id' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9_]+\.[a-z0-9_]+\z/'],
            'token' => [$this->keepsToken() ? 'nullable' : 'required', 'string', 'min:32', 'max:500', 'regex:/\A[\x21-\x7E]+\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['entity_id.regex' => __('house.entity_id'), 'token.required' => __('house.token_required')];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['base_url', 'entity_id', 'token'] as $key) {
            $value = $this->input($key);
            $merge[$key] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }
        if ($merge['base_url'] !== null) {
            $merge['base_url'] = strtolower(rtrim($merge['base_url'], '/'));
        }
        $this->merge($merge);
    }

    private function keepsToken(): bool
    {
        return HouseConnection::query()->where('base_url', $this->input('base_url'))->exists();
    }
}

<?php

namespace App\Domains\Mcp\BuilderTokens\Http;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new builder token (ADR 0034): for which builder, a name to recognise it by, and an optional expiry date. Without a
 * date the token stays valid until it is revoked (the owner's wish: the connection must not lapse on its own).
 */
final class StoreBuilderTokenRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')
                ->where('role', 'builder')->whereNull('blocked_at')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after:'.CarbonImmutable::now('Europe/Amsterdam')->toDateString(), 'before:+11 years'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['user_id.exists' => __('mcp.builder_token_not_builder')];
    }
}

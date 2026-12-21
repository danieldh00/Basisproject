<?php

namespace App\Domains\Monitor\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Token of a health API as typed in the side panel (ADR 0071): one line without spaces, at least 32 characters
 * (the contract asks for a random token), plus optionally both halves of a Cloudflare Access service token.
 */
final class StoreCredentialsRequest extends FormRequest
{
    private const string SINGLE_LINE = 'regex:/^[\x21-\x7E]+$/';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:32', 'max:500', self::SINGLE_LINE],
            'access_client_id' => ['nullable', 'string', 'max:200', self::SINGLE_LINE, 'required_with:access_client_secret'],
            'access_client_secret' => ['nullable', 'string', 'max:500', self::SINGLE_LINE, 'required_with:access_client_id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['token', 'access_client_id', 'access_client_secret'] as $key) {
            $value = $this->input($key);
            $merge[$key] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }
        $this->merge($merge);
    }
}

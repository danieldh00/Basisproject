<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Token of a source as typed in the side panel (ADR 0020): one line without spaces, plus optionally both halves
 * of a Cloudflare Access service token. Lengths stay well under what a column or a header can take.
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
            'token' => ['required', 'string', 'min:16', 'max:2000', self::SINGLE_LINE],
            'access_client_id' => ['nullable', 'string', 'max:200', self::SINGLE_LINE, 'required_with:access_client_secret'],
            'access_client_secret' => ['nullable', 'string', 'max:500', self::SINGLE_LINE, 'required_with:access_client_id'],
        ];
    }

    /** Empty strings from the form count as "not set". */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'access_client_id' => $this->trimmed('access_client_id'),
            'access_client_secret' => $this->trimmed('access_client_secret'),
            'token' => $this->trimmed('token'),
        ]);
    }

    private function trimmed(string $key): ?string
    {
        $value = $this->input($key);
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}

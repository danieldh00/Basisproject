<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Client\SourceSecrets;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by creating and updating a source.
 */
final class SourceInput
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?string $ignoreId, bool $partial): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:80', Rule::unique('external_sources', 'name')->ignore($ignoreId)],
            'base_url' => [$required, 'string', 'max:300', self::baseUrl()],
            'secret_ref' => ['sometimes', 'nullable', 'string', 'regex:'.SourceSecrets::REF_PATTERN, Rule::unique('external_sources', 'secret_ref')->ignore($ignoreId)],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /** Origin plus optional path; no credentials, query or fragment. https, or http only when allowed (tests). */
    private static function baseUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $parts = is_string($value) ? parse_url($value) : false;
            $schemes = config()->boolean('services.external_sources.allow_http') ? ['https', 'http'] : ['https'];
            if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', $schemes, true) || ($parts['host'] ?? '') === ''
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                $fail(__('external_sources.base_url'));
            }
        };
    }

    /**
     * Coupling a token file on the server to an address is as sensitive as entering a token (ADR 0020), so it needs the
     * same recent password confirmation; the answer is the one of the `password.confirm` middleware.
     */
    public static function requireConfirmedPassword(Request $request): void
    {
        $confirmed = $request->hasSession() ? $request->session()->get('auth.password_confirmed_at', 0) : 0;
        $age = Date::now()->unix() - (is_numeric($confirmed) ? (int) $confirmed : 0);
        abort_if($age > config()->integer('auth.password_timeout'), 423, 'Password confirmation required.');
    }

    /** Without trailing slash, so the client can append the API path. */
    public static function normalizeUrl(string $url): string
    {
        return rtrim(trim($url), '/');
    }
}

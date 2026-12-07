<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Client\SourceSecrets;
use Closure;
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

    /** Without trailing slash, so the client can append the API path. */
    public static function normalizeUrl(string $url): string
    {
        return rtrim(trim($url), '/');
    }
}

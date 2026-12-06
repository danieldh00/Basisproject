<?php

namespace App\Domains\ExternalSource\Client;

use SensitiveParameter;

/**
 * Secrets of one source, read from its own folder in the queue container. Never logged, stored or returned.
 */
final readonly class SourceCredentials
{
    public function __construct(
        #[SensitiveParameter] public string $token,
        #[SensitiveParameter] public ?string $accessClientId = null,
        #[SensitiveParameter] public ?string $accessClientSecret = null,
    ) {}

    /**
     * Request headers: bearer token, plus the Cloudflare Access service token when both halves are set.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        $headers = ['Authorization' => 'Bearer '.$this->token];
        if ($this->accessClientId !== null && $this->accessClientSecret !== null) {
            $headers['CF-Access-Client-Id'] = $this->accessClientId;
            $headers['CF-Access-Client-Secret'] = $this->accessClientSecret;
        }

        return $headers;
    }
}

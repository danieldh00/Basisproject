<?php

namespace App\Domains\ExternalSource\Client;

/**
 * Reads the secrets of one source from <secrets_dir>/<secret_ref>/ (ADR 0018): `token` (required),
 * `cf_access_client_id` and `cf_access_client_secret` (optional). One folder per source, so a missing or broken
 * secret only affects that source. Read on every use: a new token works without restarting the queue.
 */
final class SourceSecrets
{
    public const string REF_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    /**
     * @throws SourceRequestFailed no_secret when the folder or the token is missing
     */
    public function for(string $secretRef): SourceCredentials
    {
        if (preg_match(self::REF_PATTERN, $secretRef) !== 1) {
            throw new SourceRequestFailed(SourceError::NoSecret, 'invalid reference');
        }
        $dir = rtrim(config()->string('services.external_sources.secrets_dir'), '/').'/'.$secretRef;
        $token = $this->read($dir.'/token');
        if ($token === null) {
            throw new SourceRequestFailed(SourceError::NoSecret);
        }

        return new SourceCredentials($token, $this->read($dir.'/cf_access_client_id'), $this->read($dir.'/cf_access_client_secret'));
    }

    /** A trimmed, non-empty single line, or null when the file is missing, unreadable or empty. */
    private function read(string $file): ?string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }
        $value = trim((string) file_get_contents($file, false, null, 0, 4096));

        return $value === '' || preg_match('/[\r\n]/', $value) === 1 ? null : $value;
    }
}

<?php

namespace App\Domains\ExternalSource\Client;

use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Finds the secrets of one source (ADR 0020): first the token set in the app (encrypted in the database), else the
 * file fallback <secrets_dir>/<secret_ref>/ from ADR 0018 (`token`, optional `cf_access_client_id` and
 * `cf_access_client_secret`). Read on every use: a new token works without restarting the queue.
 */
final class SourceSecrets
{
    public const string REF_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    /**
     * @throws SourceRequestFailed no_secret when neither the app nor the file has a token, or the app token cannot
     *                             be decrypted
     */
    public function for(ExternalSource $source): SourceCredentials
    {
        $stored = ExternalSourceCredential::query()
            ->select(['id', 'token', 'access_client_id', 'access_client_secret'])
            ->where('source_id', $source->id)->first();
        if ($stored !== null) {
            try {
                return new SourceCredentials($stored->token, $stored->access_client_id, $stored->access_client_secret);
            } catch (DecryptException) {
                // APP_KEY changed without the old key in APP_PREVIOUS_KEYS: show it as a status, not a failed job.
                throw new SourceRequestFailed(SourceError::NoSecret, 'stored token cannot be decrypted (APP_KEY changed?)');
            }
        }

        return $this->fromFile($source->secret_ref);
    }

    /**
     * @throws SourceRequestFailed
     */
    private function fromFile(?string $secretRef): SourceCredentials
    {
        if ($secretRef === null || preg_match(self::REF_PATTERN, $secretRef) !== 1) {
            throw new SourceRequestFailed(SourceError::NoSecret, 'no token in the app and no file reference');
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

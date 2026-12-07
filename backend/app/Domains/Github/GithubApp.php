<?php

namespace App\Domains\Github;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The GitHub App the dashboard created for itself (ADR 0021), at most one. Secrets are encrypted with APP_KEY and
 * only decrypted in the queue, which signs a short JWT with the private key to get one-hour installation tokens.
 *
 * @property string $id
 * @property int $app_id
 * @property string $slug
 * @property string $name
 * @property string $owner_login
 * @property string $html_url
 * @property string $client_id
 * @property string $client_secret
 * @property string $private_key PEM
 * @property string|null $webhook_secret
 * @property int|null $installation_id
 * @property string|null $installation_account
 * @property string|null $installation_url
 * @property CarbonImmutable|null $installed_at
 * @property array<string, string>|null $permissions granted read permissions, from the last installation token (ADR 0022)
 * @property CarbonImmutable|null $permissions_checked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class GithubApp extends Model
{
    use HasUuids;

    /** Everything the status screen needs; never the secrets. */
    public const array STATUS_COLUMNS = ['id', 'app_id', 'slug', 'name', 'owner_login', 'html_url', 'installation_id', 'installation_account', 'installation_url', 'installed_at', 'permissions', 'permissions_checked_at', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['app_id', 'slug', 'name', 'owner_login', 'html_url', 'client_id', 'client_secret', 'private_key', 'webhook_secret'];

    /** @var list<string> */
    protected $hidden = ['client_secret', 'private_key', 'webhook_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'app_id' => 'integer',
            'installation_id' => 'integer',
            'client_secret' => 'encrypted',
            'private_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'installed_at' => 'immutable_datetime',
            'permissions' => 'array',
            'permissions_checked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The app's settings page on GitHub (rename, delete, permissions). */
    public function settingsUrl(): string
    {
        return 'https://github.com/settings/apps/'.rawurlencode($this->slug);
    }

    /** The app's permission settings on GitHub, where a newly required permission is added. */
    public function permissionsUrl(): string
    {
        return $this->settingsUrl().'/permissions';
    }

    /** Where the owner installs the app and picks repositories. */
    public function installUrl(string $state): string
    {
        return 'https://github.com/apps/'.rawurlencode($this->slug).'/installations/new?state='.rawurlencode($state);
    }
}

<?php

namespace App\Domains\ExternalSource;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The token (and optional Cloudflare Access service token) of one source, set in the app (ADR 0020).
 * Encrypted with APP_KEY; only the queue decrypts it to call the source. Never serialized to the API:
 * the screen gets token_hint (last four characters) and updated_at.
 *
 * @property string $id
 * @property string $source_id
 * @property string $token
 * @property string|null $access_client_id
 * @property string|null $access_client_secret
 * @property string $token_hint
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ExternalSourceCredential extends Model
{
    use HasUuids;

    /** Columns for the status on screen; never the secrets. */
    public const array STATUS_COLUMNS = ['source_id', 'token_hint', 'access_client_id', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['source_id', 'token', 'access_client_id', 'access_client_secret', 'token_hint'];

    /** @var list<string> */
    protected $hidden = ['token', 'access_client_id', 'access_client_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'access_client_id' => 'encrypted',
            'access_client_secret' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The bearer token (and optional Cloudflare Access service token) of one health API (ADR 0071). Encrypted with
 * APP_KEY, decrypted only by the queue to make the call, never in an API answer: the screen gets the last four characters.
 *
 * @property string $id
 * @property string $monitor_id
 * @property string $token
 * @property string|null $access_client_id
 * @property string|null $access_client_secret
 * @property string $token_hint
 * @property CarbonImmutable $updated_at
 */
final class MonitorCredential extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['monitor_id', 'token', 'access_client_id', 'access_client_secret', 'token_hint'];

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
            'updated_at' => 'immutable_datetime',
        ];
    }
}

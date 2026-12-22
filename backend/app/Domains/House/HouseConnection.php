<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The Home Assistant behind the live house page (ADR 0077), at most one. The token is encrypted with APP_KEY and only
 * decrypted by the listener to make the call; the screen gets the last four characters.
 *
 * @property string $id
 * @property string $base_url
 * @property string $token
 * @property string $token_hint
 * @property string $entity_id
 * @property string|null $error
 * @property CarbonImmutable|null $checked_at
 */
final class HouseConnection extends Model
{
    use HasUuids;

    /** Everything except the token. */
    public const array STATUS_COLUMNS = ['id', 'base_url', 'token_hint', 'entity_id', 'error', 'checked_at'];

    /** @var list<string> */
    protected $fillable = ['base_url', 'token', 'token_hint', 'entity_id', 'error', 'checked_at'];

    /** @var list<string> */
    protected $hidden = ['token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'checked_at' => 'immutable_datetime',
        ];
    }
}

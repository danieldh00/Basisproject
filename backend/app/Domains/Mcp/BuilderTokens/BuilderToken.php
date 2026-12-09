<?php

namespace App\Domains\Mcp\BuilderTokens;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A long-lived bearer token of a builder account for /mcp (ADR 0034). Only the SHA-256 of the token is stored; the
 * token itself is shown once at creation. Revoking sets revoked_at; the row stays for the list and the audit log.
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $token_hash
 * @property string $hint
 * @property string|null $created_by
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 */
final class BuilderToken extends Model
{
    use HasUuids;

    /** Columns the list and the authentication need; never more than these. */
    public const array COLUMNS = ['id', 'user_id', 'name', 'hint', 'expires_at', 'last_used_at', 'revoked_at', 'created_at'];

    protected $table = 'builder_tokens';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'expires_at' => null,
        'last_used_at' => null,
        'revoked_at' => null,
    ];

    public function isUsable(CarbonImmutable $now): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isAfter($now));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

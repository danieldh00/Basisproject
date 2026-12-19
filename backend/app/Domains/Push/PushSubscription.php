<?php

namespace App\Domains\Push;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One browser or phone that agreed to push notifications (ADR 0053).
 *
 * @property string $id
 * @property string $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $p256dh
 * @property string $auth
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 */
final class PushSubscription extends Model
{
    use HasUuids;

    /** Columns every read needs; never SELECT *. */
    public const array COLUMNS = ['id', 'user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'user_agent', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'user_agent'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}

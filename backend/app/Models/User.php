<?php

namespace App\Models;

use App\Domains\Team\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * An account of the dashboard: the owner (everything) or a member who only sees the projects shared with them
 * (ADR 0026). Authenticated via Sanctum SPA cookies; the MCP connector uses Passport bearer tokens (ADR 0019).
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property bool $notify_questions mail about an open question (ADR 0044)
 * @property CarbonImmutable|null $report_notice_at last notice about a question or test; opens the bundling window (ADR 0091)
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable, TwoFactorAuthenticatable;

    /**
     * Defaults so a freshly created model has the 2FA columns loaded (strict mode forbids missing attributes).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'role' => 'member',
        'blocked_at' => null,
        'deleted_at' => null,
        'notify_questions' => true,
    ];

    /** The owner sees and manages everything; a member only the projects shared with them (ADR 0026). */
    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'role' => UserRole::class,
            'notify_questions' => 'boolean',
            'report_notice_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}

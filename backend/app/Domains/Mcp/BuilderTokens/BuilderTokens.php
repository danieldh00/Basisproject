<?php

namespace App\Domains\Mcp\BuilderTokens;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builder tokens (ADR 0034): the owner creates a long-lived bearer token for a builder account, so its own Claude
 * (for example a scheduled task) reaches /mcp without the OAuth flow. Only the SHA-256 is stored; revoking is
 * immediate. Creating, revoking and resolving a token live only here.
 */
final class BuilderTokens
{
    /** Recognisable prefix: the middleware only looks up tokens with it, and secret scanners can find leaked ones. */
    public const string PREFIX = 'dhb_';

    /** At most this many active tokens per builder: one per scheduled task is plenty. */
    public const int MAX_ACTIVE_PER_USER = 5;

    /** "Laatst gebruikt" is written at most this often per token, not on every MCP call. */
    private const int TOUCH_EVERY_MINUTES = 5;

    /** The user columns an MCP request needs (roles, 2FA check, audit). Never the password or 2FA secrets. */
    private const array USER_COLUMNS = ['id', 'name', 'email', 'role', 'two_factor_confirmed_at', 'blocked_at', 'deleted_at', 'created_at', 'updated_at'];

    public function __construct(private readonly AuditLog $audit) {}

    /**
     * Every token, active ones first and then newest first, with the builder's name. Two queries.
     *
     * @return list<array{id: string, user_id: string, user_name: string, name: string, hint: string, expires_at: string|null, last_used_at: string|null, revoked_at: string|null, created_at: string|null, active: bool}>
     */
    public function list(): array
    {
        $now = CarbonImmutable::now();
        $tokens = BuilderToken::query()->select(BuilderToken::COLUMNS)->orderByRaw('revoked_at IS NULL DESC')->orderByDesc('created_at')->limit(200)->get();
        /** @var array<string, string> $names */
        $names = User::query()->whereIn('id', $tokens->pluck('user_id')->unique()->all())->pluck('name', 'id')->all();

        return array_values($tokens->map(fn (BuilderToken $token): array => self::present($token, $names[$token->user_id] ?? '', $now))->all());
    }

    /**
     * Creates a token for a builder. Returns the stored token and the plain token, which is never retrievable again.
     *
     * @return array{token: BuilderToken, plain: string}|null null when the builder already has the maximum of active tokens
     */
    public function create(User $builder, string $name, ?CarbonImmutable $expiresAt, User $owner): ?array
    {
        return DB::transaction(function () use ($builder, $name, $expiresAt, $owner): ?array {
            // Lock the builder row: two parallel requests cannot both pass the cap.
            User::query()->whereKey($builder->id)->lockForUpdate()->value('id');
            if ($this->activeQuery($builder->id)->count() >= self::MAX_ACTIVE_PER_USER) {
                return null;
            }
            $plain = self::PREFIX.Str::random(48);
            $token = new BuilderToken;
            $token->user_id = $builder->id;
            $token->name = $name;
            $token->token_hash = self::hash($plain);
            $token->hint = substr($plain, -4);
            $token->created_by = $owner->id;
            $token->expires_at = $expiresAt;
            $token->save();
            $this->audit->record('mcp.builder_token_created', $owner->id, [
                'token' => $token->id,
                'builder' => $builder->id,
                'expires_at' => $expiresAt?->utc()->toIso8601ZuluString(),
            ]);

            return ['token' => $token, 'plain' => $plain];
        });
    }

    /** @return bool false when the token does not exist or was already revoked */
    public function revoke(string $tokenId, User $owner): bool
    {
        return DB::transaction(function () use ($tokenId, $owner): bool {
            $token = BuilderToken::query()->select(['id', 'user_id', 'revoked_at'])->whereKey($tokenId)->lockForUpdate()->first();
            if ($token === null || $token->revoked_at !== null) {
                return false;
            }
            $token->revoked_at = CarbonImmutable::now();
            $token->save();
            $this->audit->record('mcp.builder_token_revoked', $owner->id, ['token' => $token->id, 'builder' => $token->user_id]);

            return true;
        });
    }

    /** Revokes every token of a user (blocking, deleting). @return int the number of tokens that were still active */
    public function revokeAllOf(string $userId): int
    {
        return BuilderToken::query()->where('user_id', $userId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The builder behind a plain token, or null: unknown, revoked or expired token, or an account that is no longer an
     * active builder (role changed, blocked, deleted). Marks the token as used.
     *
     * @return array{user: User, token: BuilderToken}|null
     */
    public function resolve(string $plain): ?array
    {
        if (! str_starts_with($plain, self::PREFIX) || strlen($plain) > 200) {
            return null;
        }
        $now = CarbonImmutable::now();
        $token = BuilderToken::query()->select([...BuilderToken::COLUMNS, 'token_hash'])->where('token_hash', self::hash($plain))->first();
        if ($token === null || ! hash_equals($token->token_hash, self::hash($plain)) || ! $token->isUsable($now)) {
            return null;
        }
        $user = User::query()->select(self::USER_COLUMNS)->find($token->user_id);
        if (! $user instanceof User || $user->role !== UserRole::Builder || $user->blocked_at !== null || $user->deleted_at !== null) {
            return null;
        }
        if ($token->last_used_at === null || $token->last_used_at->addMinutes(self::TOUCH_EVERY_MINUTES)->isBefore($now)) {
            BuilderToken::query()->whereKey($token->id)->update(['last_used_at' => $now]);
        }

        return ['user' => $user, 'token' => $token];
    }

    /**
     * The fields the owner's screen shows. Never the hash.
     *
     * @return array{id: string, user_id: string, user_name: string, name: string, hint: string, expires_at: string|null, last_used_at: string|null, revoked_at: string|null, created_at: string|null, active: bool}
     */
    public static function present(BuilderToken $token, string $userName, CarbonImmutable $now): array
    {
        return [
            'id' => $token->id,
            'user_id' => $token->user_id,
            'user_name' => $userName,
            'name' => $token->name,
            'hint' => $token->hint,
            'expires_at' => $token->expires_at?->utc()->toIso8601ZuluString(),
            'last_used_at' => $token->last_used_at?->utc()->toIso8601ZuluString(),
            'revoked_at' => $token->revoked_at?->utc()->toIso8601ZuluString(),
            'created_at' => $token->created_at?->utc()->toIso8601ZuluString(),
            'active' => $token->isUsable($now),
        ];
    }

    /** @return Builder<BuilderToken> */
    private function activeQuery(string $userId): Builder
    {
        return BuilderToken::query()->where('user_id', $userId)->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    private static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}

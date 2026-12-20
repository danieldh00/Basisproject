<?php

namespace App\Domains\Wine;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The saved answers of the taste quiz (ADR 0068), one row per user.
 *
 * @property string $user_id
 * @property array<string, string|list<string>> $answers
 * @property CarbonImmutable $updated_at
 */
final class WineQuiz extends Model
{
    public $incrementing = false;

    protected $table = 'wine_quiz';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['user_id', 'answers'];

    /** The saved quiz of a user, or null. */
    public static function forUser(mixed $userId): ?self
    {
        return ! is_string($userId) ? null : self::query()->select(['user_id', 'answers', 'created_at', 'updated_at'])->whereKey($userId)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['answers' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}

<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the listener read from Home Assistant for the page (ADR 0080). The app container has no egress, so the page
 * asks for a reading, the listener fetches it, and the page finds it here.
 *
 * @property string $id
 * @property string $key
 * @property array<string, mixed>|null $content
 * @property string|null $error
 * @property CarbonImmutable|null $wanted_at
 * @property CarbonImmutable|null $tried_at
 * @property CarbonImmutable|null $fetched_at
 */
final class HouseReading extends Model
{
    use HasUuids;

    public const string DEVICES = 'devices';

    public const string STATES = 'states';

    public const string FORECAST = 'forecast';

    /** @var list<string> */
    protected $fillable = ['key', 'content', 'error', 'wanted_at', 'tried_at', 'fetched_at'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => 'encrypted:array',
            'wanted_at' => 'immutable_datetime',
            'tried_at' => 'immutable_datetime',
            'fetched_at' => 'immutable_datetime',
        ];
    }

    public static function named(string $key): ?self
    {
        return self::query()->select(['id', 'key', 'content', 'error', 'wanted_at', 'tried_at', 'fetched_at'])->where('key', $key)->first();
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public static function store(string $key, array $content): void
    {
        $now = now();
        self::query()->updateOrCreate(['key' => $key], ['content' => $content, 'error' => null, 'wanted_at' => null, 'tried_at' => $now, 'fetched_at' => $now]);
    }

    /** Keeps the last good content: the page shows it with its age. */
    public static function failed(string $key, string $error): void
    {
        self::query()->updateOrCreate(['key' => $key], ['error' => $error, 'wanted_at' => null, 'tried_at' => now()]);
    }

    /** For another connection or none: only the kept days stay (ADR 0082), because Home Assistant has forgotten most of them. */
    public static function forget(): void
    {
        self::query()->where(static fn (Builder $query): Builder => $query->whereNot('key', 'like', HouseDay::PREFIX.'%')->orWhereNull('content'))->delete();
    }
}

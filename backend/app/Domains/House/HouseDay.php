<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;

/**
 * What one day looked like (ADR 0082): the weather and which lamps were on. Home Assistant forgets this after its
 * recorder period, so a finished day is fetched once and kept here for good.
 */
final readonly class HouseDay
{
    public const string PREFIX = 'log:';

    private const string ZONE = 'Europe/Amsterdam';

    private const int REFRESH_MINUTES = 5;

    /** How far back Home Assistant normally still remembers; older days are not asked for by themselves. */
    private const int REMEMBERED_DAYS = 9;

    private function __construct(public string $key, public CarbonImmutable $start, public CarbonImmutable $end) {}

    public static function on(string $date): self
    {
        $start = CarbonImmutable::parse($date, self::ZONE)->startOfDay();

        return new self(self::PREFIX.$start->toDateString(), $start, $start->addDay());
    }

    public static function fromKey(string $key): ?self
    {
        return preg_match('/\Alog:(\d{4}-\d{2}-\d{2})\z/', $key, $found) === 1 ? self::on($found[1]) : null;
    }

    /** A finished day never changes once it was read after its end. */
    public function fresh(CarbonImmutable $fetchedAt): bool
    {
        return $fetchedAt->greaterThan($this->end) || $fetchedAt->addMinutes(self::REFRESH_MINUTES)->isFuture();
    }

    /** The oldest finished day that is not kept yet and that Home Assistant still remembers. */
    public static function missing(): ?self
    {
        $today = CarbonImmutable::now(self::ZONE)->startOfDay();
        $days = array_map(static fn (int $ago): self => self::on($today->subDays($ago)->toDateString()), range(self::REMEMBERED_DAYS, 1));
        $kept = HouseReading::query()->whereIn('key', array_map(static fn (self $day): string => $day->key, $days))->get(['id', 'key', 'fetched_at', 'tried_at'])->keyBy('key');
        foreach ($days as $day) {
            $reading = $kept->get($day->key);
            $done = $reading?->fetched_at !== null && $day->fresh($reading->fetched_at);
            $justTried = $reading?->tried_at?->addHour()->isFuture() === true;
            if (! $done && ! $justTried) {
                return $day;
            }
        }

        return null;
    }
}

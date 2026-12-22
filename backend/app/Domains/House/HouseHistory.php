<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;

/**
 * One piece of history the page can ask for (ADR 0079): a day, week, month or year of all meters, or the last 24 hours
 * of one device. The key names it, so the listener can work out what to fetch from the key alone.
 */
final readonly class HouseHistory
{
    public const array PERIODS = ['day' => 'hour', 'week' => 'day', 'month' => 'day', 'year' => 'month'];

    private const string ZONE = 'Europe/Amsterdam';

    private const int REFRESH_MINUTES = 5;

    private function __construct(
        public string $key,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        /** Size of one step in Home Assistant's words. */
        public string $step,
        public ?string $device,
    ) {}

    public static function period(string $period, string $date): self
    {
        $day = CarbonImmutable::parse($date, self::ZONE)->startOfDay();
        [$start, $end] = match ($period) {
            'week' => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
            'month' => [$day->startOfMonth(), $day->startOfMonth()->addMonth()],
            'year' => [$day->startOfYear(), $day->startOfYear()->addYear()],
            default => [$day, $day->addDay()],
        };

        return new self($period.':'.$start->toDateString(), $start, $end, self::PERIODS[$period] ?? 'hour', null);
    }

    public static function device(string $id): self
    {
        $end = CarbonImmutable::now(self::ZONE);

        return new self('device:'.$id, $end->subDay(), $end, '5minute', $id);
    }

    public static function fromKey(string $key): ?self
    {
        [$kind, $rest] = [...explode(':', $key, 2), ''];

        return match (true) {
            $kind === 'device' && $rest !== '' => self::device($rest),
            isset(self::PERIODS[$kind]) && $rest !== '' => self::period($kind, $rest),
            default => null,
        };
    }

    /** A finished period never changes once it was read after its last hour was added up; anything else is read again. */
    public function fresh(CarbonImmutable $fetchedAt): bool
    {
        return $fetchedAt->greaterThan($this->end->addHours(2)) && $this->device === null
            || $fetchedAt->addMinutes(self::REFRESH_MINUTES)->isFuture();
    }
}

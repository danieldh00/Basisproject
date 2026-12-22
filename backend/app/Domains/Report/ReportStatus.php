<?php

namespace App\Domains\Report;

/**
 * Status of a report (ADR 0028). Every new report starts as Accepted: there is no manual approval step. Testing (ADR 0074)
 * waits for the reporter to try the change out; the approval is stored next to the status. Done and Rejected
 * are final; only the owner reopens them. The Dutch labels are what reporters and builders see and type.
 */
enum ReportStatus: string
{
    case Accepted = 'accepted';
    case Question = 'question';
    case Building = 'building';
    case PrOpen = 'pr_open';
    case Testing = 'testing';
    case Done = 'done';
    case Rejected = 'rejected';

    /** Statuses that still need work; list-open-requests shows these by default. */
    public const array OPEN = ['accepted', 'question', 'building', 'pr_open', 'testing'];

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'akkoord',
            self::Question => 'vraag open',
            self::Building => 'in bouw',
            self::PrOpen => 'PR open',
            self::Testing => 'te testen',
            self::Done => 'klaar',
            self::Rejected => 'afgewezen',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Done || $this === self::Rejected;
    }

    /**
     * Reads a status as a person or Claude writes it: the Dutch label ("vraag open", "in_bouw", "PR open") or the
     * English value. Returns null for anything else.
     */
    public static function parse(string $value): ?self
    {
        $key = str_replace([' ', '-'], '_', mb_strtolower(trim($value)));
        foreach (self::cases() as $case) {
            if ($key === $case->value || $key === str_replace(' ', '_', mb_strtolower($case->label()))) {
                return $case;
            }
        }

        return null;
    }

    /** @return list<string> the English values, for MCP tool descriptions and errors */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** @return list<string> the Dutch labels */
    public static function labels(): array
    {
        return array_map(static fn (self $case): string => $case->label(), self::cases());
    }
}

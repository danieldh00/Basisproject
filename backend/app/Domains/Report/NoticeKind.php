<?php

namespace App\Domains\Report;

use App\Domains\Push\PushTopic;

/** The notices about a report that are bundled per person (ADR 0091). */
enum NoticeKind: string
{
    case Testing = 'testing';
    case Question = 'question';
    /** Claude approved a request it tested itself (ADR 0094). */
    case Approved = 'approved';

    /** Whether the notice still says something true about the report. */
    public function stillHolds(Report $report): bool
    {
        return match ($this) {
            self::Testing => $report->status === ReportStatus::Testing && $report->approved_at === null,
            self::Question => $report->status === ReportStatus::Question,
            // Also once it is done: a release soon after the approval must not hide who gave it.
            self::Approved => $report->approved_at !== null && $report->approved_via === 'mcp',
        };
    }

    public function topic(): PushTopic
    {
        return match ($this) {
            self::Testing, self::Approved => PushTopic::Testing,
            self::Question => PushTopic::Questions,
        };
    }

    /** "1 taak te testen", "3 vragen". */
    public function count(int $count): string
    {
        return match ($this) {
            self::Testing => $count === 1 ? '1 taak te testen' : $count.' taken te testen',
            self::Question => $count === 1 ? '1 vraag' : $count.' vragen',
            self::Approved => $count === 1 ? '1 akkoord door Claude' : $count.' akkoorden door Claude',
        };
    }
}

<?php

namespace App\Domains\Report;

use App\Domains\Push\PushTopic;

/** The notices about a report that are bundled per person (ADR 0091). */
enum NoticeKind: string
{
    case Testing = 'testing';
    case Question = 'question';

    public function status(): ReportStatus
    {
        return match ($this) {
            self::Testing => ReportStatus::Testing,
            self::Question => ReportStatus::Question,
        };
    }

    public function topic(): PushTopic
    {
        return match ($this) {
            self::Testing => PushTopic::Testing,
            self::Question => PushTopic::Questions,
        };
    }

    /** "1 taak te testen", "3 vragen". */
    public function count(int $count): string
    {
        return match ($this) {
            self::Testing => $count === 1 ? '1 taak te testen' : $count.' taken te testen',
            self::Question => $count === 1 ? '1 vraag' : $count.' vragen',
        };
    }
}

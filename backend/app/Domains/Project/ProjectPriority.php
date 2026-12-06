<?php

namespace App\Domains\Project;

enum ProjectPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    /** Sort weight: high first. */
    public function weight(): int
    {
        return match ($this) {
            self::High => 3,
            self::Normal => 2,
            self::Low => 1,
        };
    }
}

<?php

namespace App\Domains\Project;

enum ProjectPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    /** Sort rank in lists, most urgent first. A new case must get a rank here (match is exhaustive). */
    public function rank(): int
    {
        return match ($this) {
            self::High => 0,
            self::Normal => 1,
            self::Low => 2,
        };
    }

    /**
     * SQL expression with bindings that sorts on rank(), so the order has one source.
     *
     * Only placeholders are concatenated, never values, so the SQL stays a literal string.
     *
     * @return array{0: literal-string, 1: list<string|int>}
     */
    public static function orderBySql(): array
    {
        $sql = 'CASE priority';
        $bindings = [];
        foreach (self::cases() as $case) {
            $sql .= ' WHEN ? THEN ?';
            $bindings[] = $case->value;
            $bindings[] = $case->rank();
        }

        return [$sql.' END', $bindings];
    }
}

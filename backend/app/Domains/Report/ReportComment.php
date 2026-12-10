<?php

namespace App\Domains\Report;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One message in the conversation of a report (ADR 0028): a comment, a status change, or the reporter's choice of a
 * mockup option. Never edited; the conversation is the history.
 *
 * @property string $id
 * @property string $report_id
 * @property string|null $user_id
 * @property string $kind
 * @property string $body
 * @property string|null $via mcp (through the AI connection) or dashboard; null for older lines (ADR 0033)
 * @property CarbonImmutable $created_at
 */
final class ReportComment extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    public const array COLUMNS = ['id', 'report_id', 'user_id', 'kind', 'body', 'via', 'created_at'];

    public const int MAX_LENGTH = 10000;

    /** A cap on real comments per report: a runaway loop cannot fill the database. */
    public const int MAX_PER_REPORT = 300;

    /** A cap on all lines together (comments, status lines, choices): status changes can go back and forth. */
    public const int MAX_LINES_PER_REPORT = 2 * self::MAX_PER_REPORT;

    protected $table = 'report_comments';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}

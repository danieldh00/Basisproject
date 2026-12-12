<?php

namespace App\Domains\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One send attempt of an outgoing mail (ADR 0049).
 *
 * @property string $id
 * @property string $status
 * @property string $recipients
 * @property string $subject
 * @property string|null $report_id
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
final class MailLogEntry extends Model
{
    use HasUuids;

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    public const int RETENTION_DAYS = 90;

    public $timestamps = false;

    protected $table = 'mail_log';

    /** @var list<string> */
    protected $fillable = ['status', 'recipients', 'subject', 'report_id', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}

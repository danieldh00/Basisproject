<?php

namespace App\Domains\Microsoft;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A mail that was handled (ADR 0045): only its Message-ID and what came of it, never the content or the sender.
 *
 * @property string $id
 * @property string $message_id
 * @property string $result
 * @property string|null $report_id
 */
final class InboundMail extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['message_id', 'result', 'report_id', 'received_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}

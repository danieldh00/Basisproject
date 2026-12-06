<?php

namespace App\Domains\ExternalSource\Changes;

/**
 * pending: queued, not answered yet; done: the source accepted it; conflict: the source had a newer version (412);
 * failed: refused or unreachable. Conflict and failed stay visible until the owner dismisses or retries them.
 */
enum ChangeStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Conflict = 'conflict';
    case Failed = 'failed';

    /** @return list<string> statuses the SPA shows next to a record */
    public static function open(): array
    {
        return [self::Pending->value, self::Conflict->value, self::Failed->value];
    }
}

<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalChange;

/**
 * The API shape of a queued change. The payload is shown back so a failed change can be corrected and retried.
 */
final class ChangeResource
{
    /**
     * @return array<string, mixed>
     */
    public static function make(ExternalChange $change, ?string $collection = null): array
    {
        return [
            'id' => $change->id,
            'collection' => $collection,
            'remote_id' => $change->remote_id,
            'action' => $change->action->value,
            'payload' => $change->payload === null ? null : (object) $change->payload,
            'base_version' => $change->base_version,
            'status' => $change->status->value,
            'error' => $change->error?->value,
            'message' => $change->message,
            'request_id' => $change->request_id,
            'processed_at' => $change->processed_at?->utc()->toIso8601ZuluString(),
            'created_at' => $change->created_at->utc()->toIso8601ZuluString(),
        ];
    }
}

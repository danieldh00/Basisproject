<?php

namespace App\Domains\ExternalSource\Changes;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Records a change the owner made and queues it for the source (ADR 0018). At most one open change per record:
 * a second edit while one is pending or in conflict would race with it, so it is refused (409) until that one is done
 * or dismissed.
 */
final class ChangeQueue
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function queue(ExternalSource $source, ExternalCollection $collection, ChangeAction $action, ?string $remoteId, ?array $payload, ?int $baseVersion, ?string $userId): ExternalChange
    {
        $change = DB::transaction(function () use ($source, $collection, $action, $remoteId, $payload, $baseVersion, $userId): ExternalChange {
            if ($remoteId !== null) {
                // Serialize edits of one record: the lock is on the mirrored row.
                DB::table('external_records')->where('collection_id', $collection->id)->where('remote_id', $remoteId)->lockForUpdate()->value('id');
                $open = ExternalChange::query()->where('collection_id', $collection->id)->where('remote_id', $remoteId)
                    ->whereIn('status', ChangeStatus::open())->exists();
                if ($open) {
                    throw new ConflictHttpException(__('external_sources.change_open'));
                }
            }
            $change = new ExternalChange;
            $change->source_id = $source->id;
            $change->collection_id = $collection->id;
            $change->remote_id = $remoteId;
            $change->action = $action;
            $change->payload = $payload;
            $change->base_version = $baseVersion;
            $change->status = ChangeStatus::Pending;
            $change->request_id = (string) Str::uuid();
            $change->user_id = $userId;
            $change->save();

            return $change;
        });

        $this->audit->record('external_source.change_queued', $userId, [
            'source' => $source->name, 'collection' => $collection->name, 'action' => $action->value,
            'remote_id' => $remoteId, 'request_id' => $change->request_id,
        ]);
        SendExternalChangeJob::dispatch($change->id, $change->request_id);

        return $change;
    }

    /** Sends a failed or conflicting change again (after the owner looked at it). Conflict: with the newest version. */
    public function retry(ExternalChange $change, ?int $baseVersion, ?string $userId): void
    {
        $previous = $change->request_id;
        $requestId = (string) Str::uuid();
        $values = ['status' => ChangeStatus::Pending->value, 'error' => null, 'message' => null, 'processed_at' => null, 'request_id' => $requestId];
        if ($baseVersion !== null) {
            $values['base_version'] = $baseVersion;
        }
        // Conditional on the request id that was read: of two retries at once (double click, two tabs) only one
        // wins; the other gets a 409 instead of sending the change a second time. A new request id also lets the
        // source see a new attempt, and both audit logs stay matchable.
        $updated = ExternalChange::query()->whereKey($change->id)->where('request_id', $previous)->update($values);
        if ($updated === 0) {
            throw new ConflictHttpException(__('external_sources.change_busy'));
        }
        $change->forceFill($values)->syncOriginal();
        $this->audit->record('external_source.change_retried', $userId, [
            'action' => $change->action->value, 'remote_id' => $change->remote_id,
            'previous_request_id' => $previous, 'request_id' => $requestId,
        ]);
        SendExternalChangeJob::dispatch($change->id, $requestId);
    }
}

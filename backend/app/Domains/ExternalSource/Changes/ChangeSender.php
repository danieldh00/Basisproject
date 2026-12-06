<?php

namespace App\Domains\ExternalSource\Changes;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\Client\AdminApiClient;
use App\Domains\ExternalSource\Client\RemoteItem;
use App\Domains\ExternalSource\Client\SourceCredentials;
use App\Domains\ExternalSource\Client\SourceError;
use App\Domains\ExternalSource\Client\SourceRequestFailed;
use App\Domains\ExternalSource\Client\SourceSecrets;
use App\Domains\ExternalSource\Client\VersionConflict;
use App\Domains\ExternalSource\Client\WriteRejected;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\RecordMirror;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends one queued change to its source with If-Match (ADR 0018) and stores the outcome:
 * done (the answer goes into the mirror), conflict (412: the source's current version goes into the mirror),
 * or failed (refused with the source's message, or unreachable). Each outcome is audited with the request id.
 */
final class ChangeSender
{
    public function __construct(
        private readonly AdminApiClient $client,
        private readonly SourceSecrets $secrets,
        private readonly RecordMirror $mirror,
        private readonly AuditLog $audit,
        private readonly RecordRules $rules,
    ) {}

    /**
     * Sends the change for one attempt. Only the job of the current attempt sends: a retry gives the change a new
     * request id, so a job still waiting from an earlier attempt finds another id and does nothing. This guards against
     * stale jobs only: a create retried after a timeout may still make a second record at the source (ADR 0018).
     * A retry of a pending change is only offered after 10 minutes (OpenChange), far beyond the job timeout, so an
     * attempt that is still running cannot overlap with its retry.
     */
    public function send(string $changeId, string $requestId): void
    {
        $change = ExternalChange::query()->select(ExternalChange::COLUMNS)->find($changeId);
        if ($change === null || $change->status !== ChangeStatus::Pending || $change->request_id !== $requestId) {
            return;
        }
        $source = ExternalSource::query()->select(ExternalSource::COLUMNS)->find($change->source_id);
        $collection = ExternalCollection::query()->select(ExternalCollection::COLUMNS)->find($change->collection_id);
        if ($source === null || $collection === null || ! $source->enabled) {
            // Switched off after queueing: the change stays pending and can be retried once the source is on again.
            return;
        }

        try {
            $item = $this->call($source, $collection, $change);
            if ($item !== null) {
                $this->mirrorAnswer($source, $collection, $change, $item);
                $change->remote_id ??= $item->id;
            } elseif ($change->action === ChangeAction::Delete) {
                // 204 carries no version; the next sync brings the tombstone. Hide it right away.
                DB::table('external_records')->where('collection_id', $collection->id)->where('remote_id', $change->remote_id)->update(['deleted' => true]);
            }
            $this->finish($change, $source, $collection, ChangeStatus::Done, null, null);
        } catch (VersionConflict $e) {
            if ($e->current !== null) {
                $this->mirrorAnswer($source, $collection, $change, $e->current);
            }
            $this->finish($change, $source, $collection, ChangeStatus::Conflict, SourceError::VersionConflict, null);
        } catch (WriteRejected $e) {
            $this->finish($change, $source, $collection, ChangeStatus::Failed, SourceError::Rejected, $e->remoteMessage === '' ? null : $e->remoteMessage);
        } catch (SourceRequestFailed $e) {
            if ($e->reason !== SourceError::NoSecret) {
                Log::warning('External source write failed', ['source' => $source->name, 'reason' => $e->getMessage(), 'request_id' => $change->request_id]);
            }
            $this->finish($change, $source, $collection, ChangeStatus::Failed, $e->reason, null);
        }
    }

    /**
     * @throws SourceRequestFailed
     */
    private function call(ExternalSource $source, ExternalCollection $collection, ExternalChange $change): ?RemoteItem
    {
        $credentials = $this->secrets->for($source->secret_ref);
        $fields = $collection->fieldNames();
        $payload = $change->payload ?? [];

        return match ($change->action) {
            ChangeAction::Create => $this->client->create($source->base_url, $credentials, $change->request_id, $collection->name, $payload, $fields),
            ChangeAction::Update => $this->client->update($source->base_url, $credentials, $change->request_id, $collection->name, (string) $change->remote_id, (int) $change->base_version, $this->rules->updateBody($collection, $payload, $this->mirrored($collection, $change)), $fields),
            ChangeAction::Delete => $this->deleteRemote($source, $collection, $change, $credentials, $fields),
        };
    }

    /**
     * @param  list<string>  $fields
     */
    private function deleteRemote(ExternalSource $source, ExternalCollection $collection, ExternalChange $change, SourceCredentials $credentials, array $fields): null
    {
        $this->client->delete($source->base_url, $credentials, $change->request_id, $collection->name, (string) $change->remote_id, (int) $change->base_version, $fields);

        return null;
    }

    private function finish(ExternalChange $change, ExternalSource $source, ExternalCollection $collection, ChangeStatus $status, ?SourceError $error, ?string $message): void
    {
        $change->status = $status;
        $change->error = $error;
        $change->message = $message;
        $change->processed_at = now()->toImmutable();
        $change->save();

        $this->audit->record('external_source.change_'.$status->value, $change->user_id, [
            'source' => $source->name, 'collection' => $collection->name, 'action' => $change->action->value,
            'remote_id' => $change->remote_id, 'request_id' => $change->request_id, 'error' => $error?->value,
        ]);
    }

    /**
     * The mirrored data of the record a change is about (empty if it is not mirrored).
     *
     * @return array<string, mixed>
     */
    private function mirrored(ExternalCollection $collection, ExternalChange $change): array
    {
        $record = ExternalRecord::query()->select(['id', 'data'])->where('collection_id', $collection->id)
            ->where('remote_id', $change->remote_id)->first();

        return $record === null ? [] : $record->data;
    }

    /**
     * Puts the source's answer into the mirror. The source has already acted, so a value PostgreSQL refuses (22xxx)
     * must not leave the change pending (a retry could create twice): it is logged and the next sync reports it.
     */
    private function mirrorAnswer(ExternalSource $source, ExternalCollection $collection, ExternalChange $change, RemoteItem $item): void
    {
        try {
            $this->mirror->upsert($source->id, $collection->id, [$item]);
        } catch (QueryException $e) {
            // 22xxx: a value PostgreSQL refuses; 23503: the collection went with an address change during the call.
            $state = (string) $e->getCode();
            if (! str_starts_with($state, '22') && $state !== '23503') {
                throw $e;
            }
            Log::warning('External source answer not mirrored', ['source' => $source->name, 'reason' => $e->getMessage(), 'request_id' => $change->request_id]);
        }
    }
}

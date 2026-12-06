<?php

namespace App\Domains\ExternalSource\Sync;

use App\Domains\ExternalSource\Client\AdminApiClient;
use App\Domains\ExternalSource\Client\ContractMeta;
use App\Domains\ExternalSource\Client\SourceCredentials;
use App\Domains\ExternalSource\Client\SourceError;
use App\Domains\ExternalSource\Client\SourceRequestFailed;
use App\Domains\ExternalSource\Client\SourceSecrets;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pulls one source into the mirror (ADR 0018): /meta first (collections and fields), then per collection the
 * changes since the last run, page by page, tombstones included. Never throws for source problems: the error code
 * lands on this source only and in the log (one warning per failed run), so other sources keep syncing.
 */
final class SourceSync
{
    /** Pages per collection per run; a big backlog continues next run instead of holding the worker. */
    private const int MAX_PAGES = 20;

    public function __construct(
        private readonly AdminApiClient $client,
        private readonly SourceSecrets $secrets,
        private readonly RecordMirror $mirror,
        /** Seconds a run may start new pages; with the last request (25 s at most) it stays under the job's 300 s. */
        private readonly int $budgetSeconds = 240,
    ) {}

    public function sync(ExternalSource $source): ?SourceError
    {
        $requestId = (string) Str::uuid();
        // A slow source with a backlog would outlast the job's timeout: past this moment no new page is started,
        // the status is still recorded and the next run continues from the saved cursor.
        $deadline = microtime(true) + $this->budgetSeconds;
        try {
            $credentials = $this->secrets->for($source->secret_ref);
            $meta = $this->client->meta($source->base_url, $credentials, $requestId);
            $collections = $this->applyMeta($source, $meta);
            if ($collections === null) {
                // The address changed while this run was under way: nothing of the old app is stored. The job queued by
                // that change, or else the next scheduled run (within 5 minutes), syncs the new address.
                return null;
            }
            $error = null;
            foreach ($collections as $collection) {
                if (microtime(true) >= $deadline) {
                    break;
                }
                // One broken collection does not stop the others; the first error is reported.
                $result = $this->syncCollection($source, $collection, $credentials, $requestId, $deadline);
                $error ??= $result;
                if (in_array($result, [SourceError::Unauthorized, SourceError::Forbidden, SourceError::RateLimited, SourceError::Unreachable], true)) {
                    break;
                }
            }
        } catch (SourceRequestFailed $e) {
            $error = $e->reason;
            $this->warn($source, $e->getMessage(), $requestId);
        }

        $this->record($source, $error);

        return $error;
    }

    /**
     * Stores the collections from /meta and marks the ones that disappeared. Returns the active collections,
     * or null when the source's address changed after this run loaded it.
     *
     * @return list<ExternalCollection>|null
     */
    private function applyMeta(ExternalSource $source, ContractMeta $meta): ?array
    {
        return DB::transaction(function () use ($source, $meta): ?array {
            // A run that loaded the source before its address changed must not bring back the old app's collections.
            $currentUrl = DB::table('external_sources')->where('id', $source->id)->lockForUpdate()->value('base_url');
            if ($currentUrl !== $source->base_url) {
                return null;
            }
            $existing = ExternalCollection::query()->select(ExternalCollection::COLUMNS)
                ->where('source_id', $source->id)->lockForUpdate()->get()->keyBy('name');
            $active = [];
            foreach ($meta->collections as $description) {
                $name = $description['name'];
                assert(is_string($name) && is_string($description['label']));
                $collection = $existing->get($name) ?? new ExternalCollection;
                $oldFields = $collection->exists ? $collection->fieldNames() : [];
                $collection->source_id = $source->id;
                $collection->name = $name;
                $collection->label = $description['label'];
                /** @var array{name: string, label: string, writable: bool, creatable: bool, deletable: bool, titleField: string|null, count: int|null, fields: list<array<string, mixed>>} $description */
                $collection->meta = $description;
                if ($collection->exists && array_diff($collection->fieldNames(), $oldFields) !== []) {
                    // Records are mirrored with the fields /meta knew then; a new field needs a full pull to be filled in.
                    $collection->cursor_since = null;
                }
                $collection->contract_version = $meta->contractVersion;
                $collection->removed_at = null;
                $collection->save();
                $active[] = $collection;
            }
            $names = array_map(fn (ExternalCollection $collection): string => $collection->name, $active);
            ExternalCollection::query()->where('source_id', $source->id)->whereNull('removed_at')
                ->whereNotIn('name', $names)->update(['removed_at' => now()]);

            DB::table('external_sources')->where('id', $source->id)->update([
                'contract_version' => $meta->contractVersion,
                'app_name' => mb_substr($meta->app, 0, 80),
                'app_version' => $meta->appVersion === '' ? null : mb_substr($meta->appVersion, 0, 40),
            ]);

            return $active;
        });
    }

    private function syncCollection(ExternalSource $source, ExternalCollection $collection, SourceCredentials $credentials, string $requestId, float $deadline): ?SourceError
    {
        $fields = $collection->fieldNames();
        // One millisecond back: whether the source reads `since` as > or >=, nothing with the same timestamp is missed.
        $since = $collection->cursor_since === null ? null : max(0, $collection->cursor_since - 1);
        $highest = $collection->cursor_since;
        $cursor = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $result = $this->client->list($source->base_url, $credentials, $requestId, $collection->name, $fields, $since, $cursor);
                $this->mirror->upsert($source->id, $collection->id, $result->items);
                foreach ($result->items as $item) {
                    $highest = max($highest ?? 0, $item->cursorValue());
                }
                // Progress is saved per page, so a failure halfway keeps what was read.
                $this->saveCursor($collection, $highest);
                $cursor = $result->nextCursor;
                if ($cursor === null || microtime(true) >= $deadline) {
                    break;
                }
            }
        } catch (SourceRequestFailed $e) {
            $this->warn($source, $collection->name.': '.$e->getMessage(), $requestId);

            return $e->reason;
        } catch (QueryException $e) {
            // Only what the source's data can cause: a value PostgreSQL refuses (22xxx), or a collection removed by an
            // address change halfway through this run (23503). Anything else is ours and fails the job loudly.
            $state = (string) $e->getCode();
            if (! str_starts_with($state, '22') && $state !== '23503') {
                throw $e;
            }
            $this->warn($source, $collection->name.': '.$e->getMessage(), $requestId);

            return SourceError::InvalidResponse;
        }

        return null;
    }

    private function saveCursor(ExternalCollection $collection, ?int $highest): void
    {
        DB::table('external_collections')->where('id', $collection->id)
            ->update(['cursor_since' => $highest, 'synced_at' => now()]);
    }

    private function record(ExternalSource $source, ?SourceError $error): void
    {
        $values = ['sync_error' => $error?->value, 'sync_attempted_at' => CarbonImmutable::now()];
        if ($error === null) {
            $values['last_sync_at'] = CarbonImmutable::now();
        }
        // Query builder: a sync is not an edit by the owner. A run for an address that has since changed reports nothing.
        DB::table('external_sources')->where('id', $source->id)->where('base_url', $source->base_url)->update($values);
    }

    private function warn(ExternalSource $source, string $reason, string $requestId): void
    {
        // No secret is ever in $reason: client exceptions carry status codes and field names only.
        if (! str_starts_with($reason, SourceError::NoSecret->value)) {
            Log::warning('External source sync failed', ['source' => $source->name, 'reason' => $reason, 'request_id' => $requestId]);
        }
    }
}

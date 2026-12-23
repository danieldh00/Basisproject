<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes a source. Another base URL may be another app: the mirror of the old one is dropped and synced afresh,
 * so data of two apps never mixes, and the stored token goes with it.
 */
final class UpdateSourceController
{
    public function __invoke(UpdateSourceRequest $request, string $source, AuditLog $audit): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        $model->fill($request->validated());
        if ($model->isDirty('base_url')) {
            $model->base_url = SourceInput::normalizeUrl($model->base_url);
        }
        $urlChanged = $model->isDirty('base_url');
        $resync = $urlChanged || $model->isDirty('secret_ref') || ($model->isDirty('enabled') && $model->enabled);

        if ($model->secret_ref !== null && ($urlChanged || $model->isDirty('secret_ref'))) {
            SourceInput::requireConfirmedPassword($request);
        }

        $droppedChanges = 0;
        DB::transaction(function () use ($model, $urlChanged, &$droppedChanges): void {
            if ($urlChanged) {
                // Open changes belong to the old app; they go with its collections (cascade) and are counted in the audit.
                $droppedChanges = DB::table('external_changes')->where('source_id', $model->id)->whereIn('status', ChangeStatus::open())->count();
                DB::table('external_collections')->where('source_id', $model->id)->delete();
                // The stored token belongs to the old address: a new one is entered (and confirmed) for the new address.
                ExternalSourceCredential::query()->where('source_id', $model->id)->delete();
                $model->contract_version = null;
                $model->app_name = null;
                $model->app_version = null;
                $model->last_sync_at = null;
                $model->sync_attempted_at = null;
                $model->sync_error = null;
            }
            $model->save();
        });

        $audit->record('external_source.updated', StoreSourceController::userId($request), ['source' => $model->name, 'url_changed' => $urlChanged, 'dropped_changes' => $droppedChanges]);
        if ($resync && $model->enabled) {
            SyncExternalSourceJob::dispatch($model->id);
        }

        return new JsonResponse(['data' => SourceResource::make(ExternalSource::findForApi($model->id))]);
    }
}

<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Removes the token set in the app (ADR 0020). Requires a recent password confirmation (route middleware).
 * A file fallback on the server, if any, takes over; a sync is queued right away so the status shows it at once.
 */
final class DestroyCredentialsController
{
    public function __invoke(Request $request, string $source, AuditLog $audit): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        $deleted = ExternalSourceCredential::query()->where('source_id', $model->id)->delete();
        if ($deleted > 0) {
            $audit->record('external_source.credentials_deleted', StoreSourceController::userId($request), ['source' => $model->name]);
            if ($model->enabled) {
                SyncExternalSourceJob::dispatch($model->id);
            }
        }

        return new JsonResponse(['data' => SourceResource::make(ExternalSource::findForApi($model->id))]);
    }
}

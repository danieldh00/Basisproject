<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Removes the token set in the app (ADR 0020). Requires a recent password confirmation (route middleware).
 * A file fallback on the server, if any, takes over from the next sync on.
 */
final class DestroyCredentialsController
{
    public function __invoke(Request $request, string $source, AuditLog $audit): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        $deleted = ExternalSourceCredential::query()->where('source_id', $model->id)->delete();
        if ($deleted > 0) {
            $audit->record('external_source.credentials_deleted', StoreSourceController::userId($request), ['source' => $model->name]);
        }

        return new JsonResponse(['data' => SourceResource::make($model)]);
    }
}

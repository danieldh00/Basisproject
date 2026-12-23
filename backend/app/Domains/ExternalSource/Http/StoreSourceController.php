<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Adds a source and queues its first sync. The token is set afterwards in the side panel (ADR 0020).
 */
final class StoreSourceController
{
    public function __invoke(StoreSourceRequest $request, AuditLog $audit): JsonResponse
    {
        $source = new ExternalSource;
        $source->fill($request->validated());
        $source->base_url = SourceInput::normalizeUrl($source->base_url);
        if ($source->secret_ref !== null) {
            SourceInput::requireConfirmedPassword($request);
        }
        // The column default, made explicit so the first sync below sees it.
        $source->enabled = $request->boolean('enabled', true);
        $source->save();

        $audit->record('external_source.created', self::userId($request), ['source' => $source->name]);
        if ($source->enabled) {
            SyncExternalSourceJob::dispatch($source->id);
        }

        return new JsonResponse(['data' => SourceResource::make(ExternalSource::findForApi($source->id))], 201);
    }

    public static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

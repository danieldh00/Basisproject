<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * "Nu synchroniseren": queues a sync of this source and answers 202 with the source as it is now.
 * The SPA reloads the source until sync_attempted_at changes.
 */
final class StartSourceSyncController
{
    public function __invoke(string $source): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        if (! $model->enabled) {
            throw ValidationException::withMessages(['enabled' => __('external_sources.disabled')]);
        }
        SyncExternalSourceJob::dispatch($model->id);

        return new JsonResponse(['data' => SourceResource::make($model)], 202);
    }
}

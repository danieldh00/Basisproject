<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Sets or replaces the token of a source (ADR 0020). Requires a recent password confirmation (route middleware).
 * Encrypted at rest; the answer only says that a token is set. A sync is queued right away: that is the connection
 * test, its outcome shows up as the source's status.
 */
final class StoreCredentialsController
{
    public function __invoke(StoreCredentialsRequest $request, string $source, AuditLog $audit): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        $token = $request->string('token')->toString();
        $accessId = $request->input('access_client_id');
        $accessSecret = $request->input('access_client_secret');

        // Locking the source serialises two saves at once, so the second replaces instead of hitting the unique key.
        $replaced = DB::transaction(function () use ($model, $token, $accessId, $accessSecret): bool {
            ExternalSource::query()->whereKey($model->id)->lockForUpdate()->value('id');
            $credential = ExternalSourceCredential::query()->select(['id', 'source_id'])->firstOrNew(['source_id' => $model->id]);
            $replaced = $credential->exists;
            $credential->fill([
                'token' => $token,
                'access_client_id' => is_string($accessId) ? $accessId : null,
                'access_client_secret' => is_string($accessSecret) ? $accessSecret : null,
                'token_hint' => mb_substr($token, -4),
            ]);
            // A save with the same values still counts as "set now".
            $credential->updated_at = now()->toImmutable();
            $credential->save();

            return $replaced;
        });

        $audit->record('external_source.credentials_set', StoreSourceController::userId($request), [
            'source' => $model->name,
            'replaced' => $replaced,
            'access' => is_string($accessId),
        ]);
        if ($model->enabled) {
            SyncExternalSourceJob::dispatch($model->id);
        }

        return new JsonResponse(['data' => SourceResource::make(ExternalSource::findForApi($model->id))]);
    }
}

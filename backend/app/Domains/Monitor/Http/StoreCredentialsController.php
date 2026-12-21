<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Project\ProjectWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets or replaces the token of a health API (ADR 0071). Needs a recent password confirmation (route middleware).
 * Encrypted at rest; the answer only shows the last four characters. A check is queued right away: that is the
 * connection test.
 */
final class StoreCredentialsController
{
    public function __invoke(StoreCredentialsRequest $request, string $monitor, AuditLog $audit, ProjectWork $work): JsonResponse
    {
        $model = Monitor::findForApi($monitor);
        if ($model->kind !== 'health') {
            throw ValidationException::withMessages(['token' => __('monitors.not_health')]);
        }
        $token = $request->string('token')->toString();
        $accessId = $request->input('access_client_id');
        $accessSecret = $request->input('access_client_secret');

        DB::transaction(function () use ($model, $token, $accessId, $accessSecret): void {
            // Locking the monitor makes two saves at once replace each other instead of hitting the unique key.
            Monitor::query()->whereKey($model->id)->lockForUpdate()->value('id');
            $credential = MonitorCredential::query()->select(['id', 'monitor_id'])->firstOrNew(['monitor_id' => $model->id]);
            $credential->fill([
                'token' => $token,
                'access_client_id' => is_string($accessId) ? $accessId : null,
                'access_client_secret' => is_string($accessSecret) ? $accessSecret : null,
                'token_hint' => mb_substr($token, -4),
            ]);
            $credential->updated_at = now()->toImmutable();
            $credential->save();
        });

        $audit->record('monitor.token_set', StoreMonitorController::userId($request), ['monitor' => $model->name, 'access' => is_string($accessId)]);
        if ($model->enabled) {
            CheckMonitorJob::dispatch($model->id);
        }

        return new JsonResponse(['data' => MonitorResource::collection([Monitor::findForApi($model->id)], true, $work)[0]]);
    }
}

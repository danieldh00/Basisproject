<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Project\ProjectWork;
use Illuminate\Http\JsonResponse;

/**
 * Changes a monitor (ADR 0071). A new address starts the log cursor over; the monitor is checked again right away, or
 * its state goes back to unknown when it is switched off or has no token (any more).
 */
final class UpdateMonitorController
{
    public function __invoke(MonitorRequest $request, string $monitor, AuditLog $audit, ProjectWork $work): JsonResponse
    {
        $model = Monitor::findForApi($monitor);
        $model->fill($request->validated());
        if ($model->isDirty('url') || $model->isDirty('min_level')) {
            $model->log_cursor = null;
            $model->logs_error = null;
        }
        if ($model->isDirty('url')) {
            $model->ssl_expires_at = null;
            $model->ssl_checked_at = null;
        }
        $addressChanged = $model->isDirty('url');
        $model->save();
        if ($addressChanged) {
            // The stored token belongs to the old address: never send it to a new host without a fresh, confirmed entry.
            MonitorCredential::query()->where('monitor_id', $model->id)->delete();
        }
        $ready = $model->kind === 'http' || MonitorCredential::query()->where('monitor_id', $model->id)->exists();
        if (! $model->enabled || ! $ready) {
            $model->rest($ready ? null : 'no_secret');
        }
        $audit->record('monitor.updated', StoreMonitorController::userId($request), ['monitor' => $model->name]);

        if ($model->enabled && $ready) {
            CheckMonitorJob::dispatch($model->id);
        }

        return new JsonResponse(['data' => MonitorResource::collection([Monitor::findForApi($model->id)], true, $work)[0]]);
    }
}

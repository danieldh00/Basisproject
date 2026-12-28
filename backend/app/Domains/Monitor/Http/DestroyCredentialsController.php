<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes the token of a health API (ADR 0071). Needs a recent password confirmation (route middleware).
 */
final class DestroyCredentialsController
{
    public function __invoke(Request $request, string $monitor, AuditLog $audit): Response
    {
        $model = Monitor::findForApi($monitor);
        MonitorCredential::query()->where('monitor_id', $model->id)->delete();
        $model->rest('no_secret');
        $audit->record('monitor.token_removed', StoreMonitorController::userId($request), ['monitor' => $model->name]);

        return new Response(null, 204);
    }
}

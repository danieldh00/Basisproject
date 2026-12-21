<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitor\Monitor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes a monitor with its token, checks and incidents (ADR 0071). Tickets it made stay on the board.
 */
final class DestroyMonitorController
{
    public function __invoke(Request $request, string $monitor, AuditLog $audit): Response
    {
        $model = Monitor::findForApi($monitor);
        $model->delete();
        $audit->record('monitor.deleted', StoreMonitorController::userId($request), ['monitor' => $model->name]);

        return new Response(null, 204);
    }
}

<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\Monitor;
use App\Domains\Project\ProjectWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Adds a monitor (ADR 0071). A plain URL is checked at once; a health API waits for its token, set in the side panel.
 */
final class StoreMonitorController
{
    public function __invoke(MonitorRequest $request, AuditLog $audit, ProjectWork $work): JsonResponse
    {
        if (Monitor::query()->count() >= Monitor::MAX) {
            throw ValidationException::withMessages(['name' => __('monitors.limit', ['max' => Monitor::MAX])]);
        }
        $monitor = new Monitor;
        $monitor->fill($request->validated());
        // The column default, made explicit so the check below sees it.
        $monitor->enabled = $request->boolean('enabled', true);
        $monitor->save();
        $audit->record('monitor.created', self::userId($request), ['monitor' => $monitor->name, 'kind' => $monitor->kind]);
        if ($monitor->enabled && $monitor->kind === 'http') {
            CheckMonitorJob::dispatch($monitor->id);
        }

        return new JsonResponse(['data' => MonitorResource::collection([Monitor::findForApi($monitor->id)], true, $work)[0]], 201);
    }

    public static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

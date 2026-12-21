<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCheck;
use App\Domains\Monitor\MonitorIncident;
use App\Domains\Project\ProjectWork;
use Illuminate\Http\JsonResponse;

/**
 * One monitor with its recent checks and incidents (ADR 0071). Owner only: the route is not in the members' list.
 */
final class ShowMonitorController
{
    public function __invoke(string $monitor, ProjectWork $work): JsonResponse
    {
        $model = Monitor::findForApi($monitor);
        $checks = MonitorCheck::query()->select(MonitorCheck::COLUMNS)->where('monitor_id', $model->id)->orderByDesc('checked_at')->limit(40)->get();
        $incidents = MonitorIncident::query()->select(MonitorIncident::COLUMNS)->where('monitor_id', $model->id)->orderByDesc('last_seen_at')->limit(20)->get();

        return new JsonResponse(['data' => [
            ...MonitorResource::collection([$model], true, $work)[0],
            'checks' => $checks->map(static fn (MonitorCheck $check): array => [
                'checked_at' => $check->checked_at->utc()->toIso8601ZuluString(),
                'ok' => $check->ok,
                'state' => $check->state,
                'status' => $check->status,
                'latency_ms' => $check->latency_ms,
                'error' => $check->error,
            ])->values()->all(),
            'incidents' => $incidents->map(static fn (MonitorIncident $incident): array => [
                'id' => $incident->id,
                'kind' => $incident->kind,
                'title' => $incident->title,
                'task_id' => $incident->task_id,
                'occurrences' => $incident->occurrences,
                'first_seen_at' => $incident->first_seen_at->utc()->toIso8601ZuluString(),
                'last_seen_at' => $incident->last_seen_at->utc()->toIso8601ZuluString(),
                'resolved_at' => $incident->resolved_at?->utc()->toIso8601ZuluString(),
            ])->values()->all(),
        ]]);
    }
}

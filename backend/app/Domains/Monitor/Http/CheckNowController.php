<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\Monitor;
use Illuminate\Http\JsonResponse;

/**
 * "Nu controleren": queues one check outside the 15-minute round (ADR 0071). The answer is only that it is queued.
 */
final class CheckNowController
{
    public function __invoke(string $monitor): JsonResponse
    {
        $model = Monitor::findForApi($monitor);
        CheckMonitorJob::dispatch($model->id);

        return new JsonResponse(['queued' => true], 202);
    }
}

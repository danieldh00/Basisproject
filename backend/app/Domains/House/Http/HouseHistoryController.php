<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\House\HouseDevices;
use App\Domains\House\HouseHistory;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * History for the energy panel and the device chart (ADR 0080). Only the listener can reach Home Assistant, so the first
 * request answers `pending` and the page asks again shortly after.
 */
final class HouseHistoryController
{
    private const int RETRY_SECONDS = 60;

    public function __invoke(HouseHistoryRequest $request): JsonResponse
    {
        abort_unless(HouseConnection::query()->exists(), 404);
        $devices = HouseDevices::current();
        $history = $request->history();
        abort_if($devices === null || ($history->device !== null && $devices->chart($history->device) === null), 404);
        HouseWatch::touch();

        $reading = HouseReading::named($history->key);
        if (self::outdated($history, $reading)) {
            HouseReading::query()->updateOrCreate(['key' => $history->key], ['wanted_at' => $reading->wanted_at ?? now()]);
        }

        return new JsonResponse(['data' => [
            'status' => match (true) {
                $reading?->content !== null => 'ready',
                $reading?->error !== null => 'failed',
                default => 'pending',
            },
            'fetched_at' => $reading?->fetched_at?->utc()->toIso8601ZuluString(),
            'start' => $history->start->utc()->toIso8601ZuluString(),
            'end' => $history->end->utc()->toIso8601ZuluString(),
            // Meter readings at the end of the last whole hour: with the live reading they give the total of today.
            'readings' => (object) ($reading->content['readings'] ?? []),
            'series' => (object) ($reading->content['series'] ?? []),
        ]], headers: ['Cache-Control' => 'no-store, private']);
    }

    private static function outdated(HouseHistory $history, ?HouseReading $reading): bool
    {
        if ($reading === null) {
            return true;
        }
        if ($reading->error !== null && $reading->tried_at?->addSeconds(self::RETRY_SECONDS)->isFuture() === true) {
            return false;
        }

        return $reading->fetched_at === null || ! $history->fresh($reading->fetched_at);
    }
}

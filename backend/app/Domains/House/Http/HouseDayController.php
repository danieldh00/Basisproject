<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\House\HouseDevices;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * The weather and the lamps of one day (ADR 0082). Like the other history: `pending` until the listener has fetched it.
 */
final class HouseDayController
{
    private const int RETRY_SECONDS = 60;

    public function __invoke(HouseDayRequest $request): JsonResponse
    {
        abort_unless(HouseConnection::query()->exists() && HouseDevices::current() !== null, 404);
        HouseWatch::touch();
        $day = $request->day();
        $reading = HouseReading::named($day->key);
        $rest = $reading?->error !== null && $reading->tried_at?->addSeconds(self::RETRY_SECONDS)->isFuture() === true;
        if (! $rest && ($reading?->fetched_at === null || ! $day->fresh($reading->fetched_at))) {
            HouseReading::query()->updateOrCreate(['key' => $day->key], ['wanted_at' => $reading->wanted_at ?? now()]);
        }

        return new JsonResponse(['data' => [
            'status' => match (true) {
                $reading?->content !== null => 'ready',
                $reading?->error !== null => 'failed',
                default => 'pending',
            },
            'fetched_at' => $reading?->fetched_at?->utc()->toIso8601ZuluString(),
            'weather' => $reading->content['weather'] ?? [],
            'lamps' => (object) ($reading->content['lamps'] ?? []),
        ]], headers: ['Cache-Control' => 'no-store, private']);
    }
}

<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\House\HouseDay;
use App\Domains\House\HouseDevices;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * The weather, the lamps and who was at home on one day (ADR 0082). Like the other history: `pending` until the listener has fetched it.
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
        $settled = $day->settled($reading);
        $rest = $reading?->error !== null && $reading->tried_at?->addSeconds(self::RETRY_SECONDS)->isFuture() === true;
        if (! $rest && ! $settled) {
            HouseReading::query()->updateOrCreate(['key' => $day->key], ['wanted_at' => $reading->wanted_at ?? now()]);
        }

        // A page on a wall tablet never closes, so the listener has no quiet moment to keep finished days. It asks for today all day long.
        $missing = $day->end->isFuture() ? HouseDay::missing() : null;
        if ($missing !== null) {
            HouseReading::query()->updateOrCreate(['key' => $missing->key], ['wanted_at' => now()]);
        }

        return new JsonResponse(['data' => [
            'status' => match (true) {
                $reading?->content !== null => 'ready',
                $reading?->error !== null => 'failed',
                default => 'pending',
            },
            // More than the kept answer: on its way, or not to be had for the moment.
            'newer' => match (true) {
                $settled => 'none',
                $rest => 'failed',
                default => 'coming',
            },
            'fetched_at' => $reading?->fetched_at?->utc()->toIso8601ZuluString(),
            'weather' => $reading->content['weather'] ?? [],
            'lamps' => (object) ($reading->content['lamps'] ?? []),
            'persons' => (object) ($reading->content['persons'] ?? []),
        ]], headers: ['Cache-Control' => 'no-store, private']);
    }
}

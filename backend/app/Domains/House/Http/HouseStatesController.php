<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseCommand;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * The state of every device in the device file, plus the forecast (ADR 0080). `live` is false when the last successful
 * read is too old; the page then greys everything out instead of showing old values as current.
 */
final class HouseStatesController
{
    public const int LIVE_SECONDS = 15;

    public function __invoke(): JsonResponse
    {
        $connection = HouseConnection::query()->select(['id', 'error'])->first();
        if ($connection !== null) {
            HouseWatch::touch();
        }
        $states = $connection === null ? null : HouseReading::named(HouseReading::STATES);
        $forecast = $connection === null ? null : HouseReading::named(HouseReading::FORECAST);

        return new JsonResponse(['data' => [
            'connected' => $connection !== null,
            'live' => $states?->fetched_at?->addSeconds(self::LIVE_SECONDS)->isFuture() ?? false,
            'error' => $connection?->error,
            'seen_at' => $states?->fetched_at?->utc()->toIso8601ZuluString(),
            // An empty list would become [] in JSON, and the page expects an object.
            'states' => (object) ($states->content ?? []),
            'commands' => HouseCommand::recent(),
            'forecast' => $forecast?->content === null ? null : [
                'fetched_at' => $forecast->fetched_at?->utc()->toIso8601ZuluString(),
                'failed' => $forecast->error !== null,
                'hours' => $forecast->content['hours'] ?? [],
                'days' => $forecast->content['days'] ?? [],
            ],
        ]], headers: ['Cache-Control' => 'no-store, private']);
    }
}

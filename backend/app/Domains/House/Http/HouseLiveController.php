<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\House\HouseState;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * The live value for the page (ADR 0077). Asking also tells the listener that someone is watching. `live` is false when
 * the last successful read is too old, so the page never shows an old value as current.
 */
final class HouseLiveController
{
    private const int LIVE_SECONDS = 15;

    public function __invoke(): JsonResponse
    {
        $connection = HouseConnection::query()->select(HouseConnection::STATUS_COLUMNS)->first();
        if ($connection === null) {
            return new JsonResponse(['data' => ['connected' => false, 'live' => false, 'error' => null, 'value' => null]]);
        }
        HouseWatch::touch();
        $state = HouseState::query()->select(['id', 'name', 'state', 'unit', 'changed_at', 'seen_at'])->where('entity_id', $connection->entity_id)->first();

        return new JsonResponse(['data' => [
            'connected' => true,
            'live' => $state !== null && $state->seen_at->addSeconds(self::LIVE_SECONDS)->isFuture(),
            'error' => $connection->error,
            'value' => $state === null ? null : [
                'name' => $state->name,
                'state' => $state->state,
                'unit' => $state->unit,
                'changed_at' => $state->changed_at->utc()->toIso8601ZuluString(),
                'seen_at' => $state->seen_at->utc()->toIso8601ZuluString(),
            ],
        ]]);
    }
}

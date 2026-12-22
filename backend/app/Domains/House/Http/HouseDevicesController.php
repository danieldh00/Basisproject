<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use App\Domains\House\HouseModel;
use App\Domains\House\HousePlacing;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;

/**
 * The devices of the live house with their rooms, as Home Assistant lists them (ADR 0080). Only the listener can reach
 * Home Assistant, so the first answer is `pending`. Null without a connection.
 */
final class HouseDevicesController
{
    public function __invoke(): JsonResponse
    {
        $data = null;
        if (HouseConnection::query()->exists()) {
            HouseWatch::touch();
            $reading = HouseReading::named(HouseReading::DEVICES);
            $data = [
                'status' => match (true) {
                    $reading?->content !== null => 'ready',
                    $reading?->error !== null => 'failed',
                    default => 'pending',
                },
                'error' => $reading?->error,
                'devices' => $reading?->content,
                'layout' => (object) HousePlacing::layout(),
                // An open page compares this with the house file it shows, and fetches the new one by itself.
                'house_at' => HouseModel::query()->select(['id', 'created_at'])->first()?->created_at?->utc()->toIso8601ZuluString(),
            ];
        }

        return new JsonResponse(['data' => $data], headers: ['Cache-Control' => 'no-store, private']);
    }
}

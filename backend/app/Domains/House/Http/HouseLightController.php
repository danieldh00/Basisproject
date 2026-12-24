<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseLight;
use Illuminate\Http\JsonResponse;

/** How far the server is with the light of the lifelike rooms (ADR 0103). */
final class HouseLightController
{
    public function __invoke(HouseLight $light): JsonResponse
    {
        return new JsonResponse(['data' => $light->all()], headers: ['Cache-Control' => 'no-store, private']);
    }
}

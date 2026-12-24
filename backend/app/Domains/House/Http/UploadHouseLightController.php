<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseLight;
use App\Domains\House\HouseRoomTicket;
use Illuminate\Http\JsonResponse;

/** One part of a package, sent with a ticket from the MCP tool `prepare-house-light-upload` (ADR 0103). */
final class UploadHouseLightController
{
    public function __invoke(UploadHouseLightRequest $request, HouseLight $light, HouseRoomTicket $tickets): JsonResponse
    {
        $complete = $light->keep($request->room(), $request->level(), $request->revision(), $request->base(), $request->parts(), $request->part(), $request->bytes(), $request->ownerId());
        if ($complete) {
            $tickets->spend($request->ticket());
        }

        return new JsonResponse(['data' => ['complete' => $complete]], headers: ['Cache-Control' => 'no-store, private']);
    }
}

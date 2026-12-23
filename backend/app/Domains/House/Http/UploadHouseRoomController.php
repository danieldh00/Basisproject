<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseRoom;
use App\Domains\House\HouseRoomTicket;
use Illuminate\Http\JsonResponse;

/** One part of a room file, sent with a ticket from the MCP tool `prepare-house-room-upload` (ADR 0093). */
final class UploadHouseRoomController
{
    public function __invoke(UploadHouseRoomRequest $request, string $part, HouseRoom $room, HouseRoomTicket $tickets, AuditLog $audit): JsonResponse
    {
        $room->keep($request->room(), $request->level(), $request->revision(), $part, $request->bytes());
        $complete = $room->revision($request->room()) === $request->revision();
        if ($complete) {
            $tickets->spend($request->ticket());
            $audit->record('house.room_saved', $request->ownerId(), ['via' => 'ticket', 'room' => $request->room()]);
        }

        // Says only whether this file is whole: the ticket gives no right to read anything of the house.
        return new JsonResponse(['data' => ['complete' => $complete]], headers: ['Cache-Control' => 'no-store, private']);
    }
}

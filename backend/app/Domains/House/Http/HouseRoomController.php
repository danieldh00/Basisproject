<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The lifelike rooms of the 3D house (ADR 0092, ADR 0095): read by the page, replaced or removed from Instellingen → Koppelingen →
 * Home Assistant. Owner only and never cached by the browser itself.
 */
final class HouseRoomController
{
    public function show(HouseRoom $room): JsonResponse
    {
        return self::answer($room);
    }

    public function part(ShowHouseRoomPartRequest $request, string $part, HouseRoom $room): Response
    {
        $bytes = $room->read($request->revision(), $part);
        abort_if($bytes === null, 404);

        return new Response($bytes, headers: [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="kamer.bin"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(StoreHouseRoomRequest $request, string $part, HouseRoom $room, AuditLog $audit): JsonResponse
    {
        $room->keep($request->room(), $request->level(), $request->revision(), $part, $request->bytes());
        if ($room->revision($request->room()) === $request->revision()) {
            $audit->record('house.room_saved', self::userId($request), ['room' => $request->room()]);
        }

        return self::answer($room);
    }

    public function destroy(DestroyHouseRoomRequest $request, HouseRoom $room, AuditLog $audit): JsonResponse
    {
        $room->remove($request->room());
        $audit->record('house.room_removed', self::userId($request), ['room' => $request->room()]);

        return self::answer($room);
    }

    private static function answer(HouseRoom $room): JsonResponse
    {
        return new JsonResponse(['data' => $room->all()], headers: ['Cache-Control' => 'no-store, private']);
    }

    private static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

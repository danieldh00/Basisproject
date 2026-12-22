<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseDevices;
use App\Domains\House\HouseReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The device file of the live house (ADR 0079): read by the page, replaced or removed from Instellingen → Koppelingen →
 * Home Assistant. Owner only and never cached.
 */
final class HouseDevicesController
{
    public function show(): JsonResponse
    {
        $devices = HouseDevices::query()->select(['id', 'content', 'created_at'])->first();

        return self::answer($devices === null ? null : [
            'uploaded_at' => $devices->created_at?->utc()->toIso8601ZuluString(),
            'devices' => $devices->content,
        ]);
    }

    public function store(StoreHouseDevicesRequest $request, AuditLog $audit): JsonResponse
    {
        $devices = DB::transaction(function () use ($request): HouseDevices {
            HouseDevices::query()->delete();
            // What was read belongs to the old list of entities.
            HouseReading::query()->delete();

            return HouseDevices::query()->create(['content' => $request->devices()]);
        });
        $audit->record('house.devices_saved', self::userId($request), []);

        return self::answer(['uploaded_at' => $devices->created_at?->utc()->toIso8601ZuluString(), 'devices' => $devices->content]);
    }

    public function destroy(Request $request, AuditLog $audit): JsonResponse
    {
        HouseDevices::query()->delete();
        HouseReading::query()->delete();
        $audit->record('house.devices_removed', self::userId($request), []);

        return self::answer(null);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private static function answer(?array $data): JsonResponse
    {
        return new JsonResponse(['data' => $data], headers: ['Cache-Control' => 'no-store, private']);
    }

    private static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

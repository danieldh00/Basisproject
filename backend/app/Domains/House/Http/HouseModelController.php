<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseFile;
use App\Domains\House\HouseModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The house file of the 3D house (ADR 0078): read by the page, replaced or removed from Instellingen → Koppelingen →
 * Home Assistant. Owner only and never cached.
 */
final class HouseModelController
{
    public function show(HouseFile $file): JsonResponse
    {
        $house = $file->current();

        return self::answer($house === null ? null : [
            'uploaded_at' => $house->created_at?->utc()->toIso8601ZuluString(),
            'model' => $house->content,
        ]);
    }

    public function store(StoreHouseModelRequest $request, HouseFile $file, AuditLog $audit): JsonResponse
    {
        $house = $file->replace($request->house());
        $audit->record('house.model_saved', self::userId($request), []);

        return self::answer(['uploaded_at' => $house->created_at?->utc()->toIso8601ZuluString(), 'model' => $house->content]);
    }

    public function destroy(Request $request, AuditLog $audit): JsonResponse
    {
        HouseModel::query()->delete();
        $audit->record('house.model_removed', self::userId($request), []);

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

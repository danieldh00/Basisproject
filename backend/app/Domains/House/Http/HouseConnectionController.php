<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseState;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Instellingen → Koppelingen → Home Assistant (ADR 0077): show, save and remove the connection. Saving makes the listener
 * try it right away; the screen follows the outcome in `error` and `checked_at`.
 */
final class HouseConnectionController
{
    public function show(): JsonResponse
    {
        // An open settings panel follows the first read, so it counts as watching too.
        HouseWatch::touch();

        return self::status();
    }

    public function store(StoreHouseConnectionRequest $request, AuditLog $audit): JsonResponse
    {
        $token = $request->input('token');
        DB::transaction(function () use ($request, $token): void {
            $old = HouseConnection::query()->select(['id', 'token', 'token_hint'])->lockForUpdate()->first();
            $kept = is_string($token) ? $token : $old?->token;
            // A new row instead of an update: a read that is still running must not write its outcome on the new settings.
            $old?->delete();
            HouseState::query()->delete();
            HouseReading::query()->delete();
            HouseConnection::query()->create([
                'base_url' => $request->string('base_url')->toString(),
                'entity_id' => $request->string('entity_id')->toString(),
                'token' => $kept,
                'token_hint' => mb_substr((string) $kept, -4),
            ]);
        });
        HouseWatch::touch();
        $audit->record('house.connection_saved', self::userId($request), ['new_token' => is_string($token)]);

        return self::status();
    }

    public function destroy(Request $request, AuditLog $audit): JsonResponse
    {
        DB::transaction(function (): void {
            HouseConnection::query()->delete();
            HouseState::query()->delete();
            HouseReading::query()->delete();
        });
        $audit->record('house.connection_removed', self::userId($request), []);

        return self::status();
    }

    private static function status(): JsonResponse
    {
        $connection = HouseConnection::query()->select(HouseConnection::STATUS_COLUMNS)->first();

        return new JsonResponse(['data' => $connection === null ? null : [
            'base_url' => $connection->base_url,
            'entity_id' => $connection->entity_id,
            'token_hint' => $connection->token_hint,
            'error' => $connection->error,
            'checked_at' => $connection->checked_at?->utc()->toIso8601ZuluString(),
        ]]);
    }

    private static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}

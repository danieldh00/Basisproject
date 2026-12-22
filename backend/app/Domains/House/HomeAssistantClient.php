<?php

namespace App\Domains\House;

use App\Domains\Monitor\MonitorUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads one entity from Home Assistant's REST API (ADR 0077). Only runs in the scheduler container: the app container
 * has no egress. Redirects are not followed, because a redirect would carry the token to another host.
 */
final class HomeAssistantClient
{
    /**
     * @return array{name: string, state: string, unit: string|null, changed_at: CarbonImmutable}
     *
     * @throws HouseFailure
     */
    public function state(HouseConnection $connection): array
    {
        $url = $connection->base_url.'/api/states/'.$connection->entity_id;
        if (! MonitorUrl::safeToCall($url)) {
            throw new HouseFailure('blocked_url');
        }
        try {
            $response = Http::withToken($connection->token)->acceptJson()->connectTimeout(4)->timeout(8)->withoutRedirecting()->get($url);
        } catch (Throwable) {
            throw new HouseFailure('unreachable');
        }

        return match ($response->status()) {
            200 => self::parse($response->json(), $connection->entity_id),
            401, 403 => throw new HouseFailure('unauthorized'),
            404 => throw new HouseFailure('entity_missing'),
            default => throw new HouseFailure('unreachable'),
        };
    }

    /**
     * @return array{name: string, state: string, unit: string|null, changed_at: CarbonImmutable}
     */
    private static function parse(mixed $json, string $entityId): array
    {
        if (! is_array($json) || ($json['entity_id'] ?? null) !== $entityId || ! is_string($json['state'] ?? null) || ! is_string($json['last_changed'] ?? null)) {
            throw new HouseFailure('invalid_response');
        }
        try {
            $changedAt = CarbonImmutable::parse($json['last_changed'])->utc();
        } catch (Throwable) {
            throw new HouseFailure('invalid_response');
        }
        $attributes = is_array($json['attributes'] ?? null) ? $json['attributes'] : [];
        $name = $attributes['friendly_name'] ?? null;
        $unit = $attributes['unit_of_measurement'] ?? null;

        return [
            'name' => mb_substr(is_string($name) && $name !== '' ? $name : $entityId, 0, 120),
            'state' => mb_substr($json['state'], 0, 255),
            'unit' => is_string($unit) && $unit !== '' ? mb_substr($unit, 0, 20) : null,
            'changed_at' => $changedAt,
        ];
    }
}

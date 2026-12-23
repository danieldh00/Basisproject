<?php

namespace App\Domains\House;

use App\Domains\Monitor\MonitorUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads Home Assistant's REST API (ADR 0077, 0080): one sensor, the states of the devices, or the forecast. Only runs in the scheduler container: the app container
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
        return self::parse(self::call($connection, 'GET', '/api/states/'.$connection->entity_id), $connection->entity_id);
    }

    /**
     * What kind of thing every entity is, for recognising devices. No states: those are only read for the entities that
     * end up in the list.
     *
     * @return array<string, array{name: string, class: string, unit: string, tracked: bool}>
     *
     * @throws HouseFailure
     */
    public function traits(HouseConnection $connection): array
    {
        $json = self::call($connection, 'GET', '/api/states');
        if (! is_array($json) || ! array_is_list($json)) {
            throw new HouseFailure('invalid_response');
        }
        $traits = [];
        foreach ($json as $item) {
            $id = is_array($item) ? ($item['entity_id'] ?? null) : null;
            if (! is_array($item) || ! is_string($id)) {
                continue;
            }
            $attributes = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];
            $text = static fn (string $key): string => is_string($attributes[$key] ?? null) ? $attributes[$key] : '';
            $traits[$id] = ['name' => $text('friendly_name'), 'class' => $text('device_class'), 'unit' => $text('unit_of_measurement'), 'tracked' => ($attributes['device_trackers'] ?? []) !== []];
        }

        return $traits;
    }

    /**
     * All allowed entities in one call. An entity Home Assistant does not know is left out.
     *
     * @param  list<string>  $allowed
     * @return array<string, array{name: string, state: string, unit: string|null, changed_at: string, reported_at: string, attributes: array<string, mixed>}>
     *
     * @throws HouseFailure
     */
    public function states(HouseConnection $connection, array $allowed): array
    {
        $json = self::call($connection, 'GET', '/api/states');
        if (! is_array($json) || ! array_is_list($json)) {
            throw new HouseFailure('invalid_response');
        }
        $allowed = array_fill_keys($allowed, true);
        $states = [];
        foreach ($json as $item) {
            $id = is_array($item) ? ($item['entity_id'] ?? null) : null;
            if (! is_array($item) || ! is_string($id) || ! isset($allowed[$id])) {
                continue;
            }
            $value = self::parse($item, $id);
            $reported = $item['last_reported'] ?? $item['last_updated'] ?? null;
            $states[$id] = [
                ...$value,
                // Where someone is stays in Home Assistant: the page only knows home or away.
                'state' => str_starts_with($id, 'person.') && ! in_array($value['state'], ['home', 'unknown', 'unavailable'], true) ? 'not_home' : $value['state'],
                'changed_at' => $value['changed_at']->toIso8601ZuluString(),
                'reported_at' => is_string($reported) ? self::time($reported)->toIso8601ZuluString() : $value['changed_at']->toIso8601ZuluString(),
                'attributes' => self::attributes($id, is_array($item['attributes'] ?? null) ? $item['attributes'] : []),
            ];
        }

        return $states;
    }

    /**
     * Calls one service, such as `light.turn_on`. Which ones is decided by HouseControl.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HouseFailure
     */
    public function act(HouseConnection $connection, string $service, array $data): void
    {
        self::call($connection, 'POST', '/api/services/'.str_replace('.', '/', $service), $data);
    }

    /**
     * The forecast per hour or per day, only the fields the source gave.
     *
     * @param  'hourly'|'daily'  $type
     * @return list<array<string, int|float|string>>
     *
     * @throws HouseFailure
     */
    public function forecast(HouseConnection $connection, string $entity, string $type = 'hourly'): array
    {
        $json = self::call($connection, 'POST', '/api/services/weather/get_forecasts?return_response', ['entity_id' => $entity, 'type' => $type]);
        $hours = data_get($json, ['service_response', $entity, 'forecast']);
        if (! is_array($hours)) {
            throw new HouseFailure('invalid_response');
        }
        $clean = [];
        foreach (array_slice($hours, 0, 48) as $hour) {
            if (! is_array($hour) || ! is_string($hour['datetime'] ?? null)) {
                throw new HouseFailure('invalid_response');
            }
            $clean[] = [
                'time' => self::time($hour['datetime'])->toIso8601ZuluString(),
                ...self::pick($hour, ['condition', 'temperature', 'templow', 'precipitation', 'precipitation_probability', 'wind_speed', 'wind_bearing', 'cloud_coverage']),
            ];
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws HouseFailure
     */
    private static function call(HouseConnection $connection, string $method, string $path, array $body = []): mixed
    {
        $url = $connection->base_url.$path;
        $addresses = MonitorUrl::addresses($url);
        if ($addresses === null || $addresses === []) {
            throw new HouseFailure($addresses === null ? 'blocked_url' : 'unreachable');
        }
        try {
            $request = Http::withToken($connection->token)->acceptJson()->connectTimeout(4)->timeout(8)->withoutRedirecting()
                ->withOptions(MonitorUrl::pinned($url, $addresses));
            $response = $method === 'POST' ? $request->post($url, $body) : $request->get($url);
        } catch (Throwable) {
            throw new HouseFailure('unreachable');
        }

        return match ($response->status()) {
            200, 201 => $response->json(),
            401, 403 => throw new HouseFailure('unauthorized'),
            404 => throw new HouseFailure('entity_missing'),
            // Home Assistant understood the command, but it or the device will not do it.
            400, 500 => throw new HouseFailure($method === 'POST' ? 'refused' : 'unreachable'),
            default => throw new HouseFailure('unreachable'),
        };
    }

    /**
     * Only what the page draws; everything else Home Assistant tells about an entity is dropped here.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function attributes(string $id, array $attributes): array
    {
        $kept = match (strstr($id, '.', true)) {
            'light' => ['brightness', 'color_temp_kelvin', 'min_color_temp_kelvin', 'max_color_temp_kelvin'],
            'climate' => ['current_temperature', 'temperature', 'hvac_action', 'min_temp', 'max_temp', 'target_temp_step'],
            'weather' => ['temperature', 'humidity', 'wind_speed', 'wind_bearing', 'cloud_coverage', 'pressure'],
            'sun' => ['elevation', 'azimuth'],
            'binary_sensor', 'sensor' => ['device_class'],
            default => [],
        };
        $clean = self::pick($attributes, $kept);
        // What the device can do, for its controls.
        foreach (['supported_color_modes', 'hvac_modes'] as $key) {
            if (is_array($attributes[$key] ?? null)) {
                $clean[$key] = array_values(array_filter(array_slice($attributes[$key], 0, 12), static fn (mixed $mode): bool => is_string($mode) && preg_match('/\A[a-z_]{1,20}\z/', $mode) === 1));
            }
        }
        $colour = $attributes['rgb_color'] ?? null;
        if (str_starts_with($id, 'light.') && is_array($colour) && count($colour) === 3) {
            $clean['rgb_color'] = array_map(static fn (mixed $part): int => is_numeric($part) ? max(0, min(255, (int) $part)) : 0, array_values($colour));
        }

        return $clean;
    }

    /**
     * @param  array<array-key, mixed>  $from
     * @param  list<string>  $keys
     * @return array<string, int|float|string>
     */
    private static function pick(array $from, array $keys): array
    {
        $clean = [];
        foreach ($keys as $key) {
            $value = $from[$key] ?? null;
            if (is_int($value) || is_float($value)) {
                $clean[$key] = $value;
            } elseif (is_string($value)) {
                $clean[$key] = mb_substr($value, 0, 40);
            }
        }

        return $clean;
    }

    private static function time(string $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            throw new HouseFailure('invalid_response');
        }
    }

    /**
     * @return array{name: string, state: string, unit: string|null, changed_at: CarbonImmutable}
     */
    private static function parse(mixed $json, string $entityId): array
    {
        if (! is_array($json) || ($json['entity_id'] ?? null) !== $entityId || ! is_string($json['state'] ?? null) || ! is_string($json['last_changed'] ?? null)) {
            throw new HouseFailure('invalid_response');
        }
        $attributes = is_array($json['attributes'] ?? null) ? $json['attributes'] : [];
        $name = $attributes['friendly_name'] ?? null;
        $unit = $attributes['unit_of_measurement'] ?? null;

        return [
            'name' => mb_substr(is_string($name) && $name !== '' ? $name : $entityId, 0, 120),
            'state' => mb_substr($json['state'], 0, 255),
            'unit' => is_string($unit) && $unit !== '' ? mb_substr($unit, 0, 20) : null,
            'changed_at' => self::time($json['last_changed']),
        ];
    }
}

<?php

namespace App\Domains\House;

/**
 * What the listener reads for the device file (ADR 0079): the states every round, the forecast every quarter of an hour,
 * and at most one piece of history per round, so the live values never wait long.
 */
final readonly class HouseRefresh
{
    private const int FORECAST_MINUTES = 15;

    private const int KEEP_DAYS = 7;

    public function __construct(private HomeAssistantClient $client, private HomeAssistantSocket $socket) {}

    /**
     * @throws HouseFailure when the states cannot be read; the rest fails on its own
     */
    public function run(HouseConnection $connection, HouseDevices $devices): void
    {
        $states = $this->client->states($connection, [...$devices->entities(), $connection->entity_id]);
        $sensor = $states[$connection->entity_id] ?? null;
        if ($sensor !== null) {
            HouseState::query()->updateOrCreate(['entity_id' => $connection->entity_id], [
                'name' => $sensor['name'], 'state' => $sensor['state'], 'unit' => $sensor['unit'], 'changed_at' => $sensor['changed_at'], 'seen_at' => now(),
            ]);
        }
        HouseReading::store(HouseReading::STATES, $states);
        $this->forecast($connection, $devices);
        $this->history($connection, $devices);
    }

    private function forecast(HouseConnection $connection, HouseDevices $devices): void
    {
        $entity = $devices->weather();
        $tried = HouseReading::query()->where('key', HouseReading::FORECAST)->value('tried_at');
        if ($entity === null || ($tried instanceof \DateTimeInterface && now()->subMinutes(self::FORECAST_MINUTES)->lessThan($tried))) {
            return;
        }
        try {
            HouseReading::store(HouseReading::FORECAST, ['hours' => $this->client->forecast($connection, $entity)]);
        } catch (HouseFailure $e) {
            HouseReading::failed(HouseReading::FORECAST, $e->reason);
        }
    }

    private function history(HouseConnection $connection, HouseDevices $devices): void
    {
        $wanted = HouseReading::query()->whereNotNull('wanted_at')->oldest('wanted_at')->value('key');
        $history = is_string($wanted) ? HouseHistory::fromKey($wanted) : null;
        if ($history === null) {
            return;
        }
        $chart = $history->device === null ? null : $devices->chart($history->device);
        $sensors = $history->device === null ? $devices->meters() : ($chart === null ? [] : [$chart]);
        try {
            $series = $sensors === [] ? [] : $this->socket->statistics($connection, $sensors, $history);
            HouseReading::store($history->key, ['start' => $history->start->getTimestamp(), 'end' => $history->end->getTimestamp(), 'series' => $series]);
        } catch (HouseFailure $e) {
            HouseReading::failed($history->key, $e->reason);
        }
        HouseReading::query()->whereNotIn('key', [HouseReading::STATES, HouseReading::FORECAST])->where('fetched_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}

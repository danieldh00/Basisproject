<?php

namespace App\Domains\House;

/**
 * What the listener reads for the page (ADR 0080): the states every round, the list of devices every minute, the forecast
 * every quarter of an hour, and at most one piece of history per round, so the live values never wait long.
 */
final readonly class HouseRefresh
{
    private const int DEVICES_SECONDS = 60;

    private const int FORECAST_MINUTES = 15;

    private const int KEEP_DAYS = 7;

    public function __construct(private HomeAssistantClient $client, private HomeAssistantSocket $socket, private HouseCommands $commands) {}

    /**
     * The devices as Home Assistant knows them now. When asking fails the last list stays in use; null when there never
     * was one.
     *
     * @throws HouseFailure when Home Assistant refuses the token: more calls could get the address banned
     */
    public function devices(HouseConnection $connection): ?HouseDevices
    {
        $tried = HouseReading::query()->where('key', HouseReading::DEVICES)->value('tried_at');
        if (! $tried instanceof \DateTimeInterface || now()->subSeconds(self::DEVICES_SECONDS)->greaterThanOrEqualTo($tried)) {
            try {
                $registry = $this->socket->registry($connection);
                HouseReading::store(HouseReading::DEVICES, HouseDiscovery::devices($registry, $this->client->traits($connection)));
            } catch (HouseFailure $e) {
                HouseReading::failed(HouseReading::DEVICES, $e->reason);
                if ($e->reason === 'unauthorized') {
                    throw $e;
                }
            }
        }

        return HouseDevices::current();
    }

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
        // After the states are stored: the page must not hear "done" next to the old state.
        $this->commands->confirm($states);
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
            $hours = $this->client->forecast($connection, $entity);
            try {
                $days = $this->client->forecast($connection, $entity, 'daily');
            } catch (HouseFailure) {
                // Not every weather source has a forecast per day; the hours are what matters.
                $days = [];
            }
            HouseReading::store(HouseReading::FORECAST, ['hours' => $hours, 'days' => $days]);
        } catch (HouseFailure $e) {
            HouseReading::failed(HouseReading::FORECAST, $e->reason);
        }
    }

    /**
     * Keeps a finished day before Home Assistant forgets it, also when nobody has the page open.
     *
     * @throws HouseFailure when Home Assistant refuses the token
     */
    public function archive(HouseConnection $connection): void
    {
        $devices = HouseDevices::current();
        $day = $devices === null ? null : HouseDay::missing();
        if ($devices !== null && $day !== null) {
            $this->day($connection, $devices, $day);
        }
    }

    /**
     * @throws HouseFailure when Home Assistant refuses the token
     */
    private function day(HouseConnection $connection, HouseDevices $devices, HouseDay $day): void
    {
        try {
            HouseReading::store($day->key, $this->socket->day($connection, $devices->weather(), $devices->lamps(), $devices->persons(), $day));
        } catch (HouseFailure $e) {
            HouseReading::failed($day->key, $e->reason);
            if ($e->reason === 'unauthorized') {
                throw $e;
            }
        }
    }

    /**
     * @throws HouseFailure when Home Assistant refuses the token
     */
    private function history(HouseConnection $connection, HouseDevices $devices): void
    {
        $wanted = HouseReading::query()->whereNotNull('wanted_at')->oldest('wanted_at')->value('key');
        $day = is_string($wanted) ? HouseDay::fromKey($wanted) : null;
        if ($day !== null) {
            $this->day($connection, $devices, $day);

            return;
        }
        $history = is_string($wanted) ? HouseHistory::fromKey($wanted) : null;
        if ($history === null) {
            return;
        }
        $chart = $history->device === null ? null : $devices->chart($history->device);
        $sensors = $history->device === null ? $devices->meters() : ($chart === null ? [] : [$chart]);
        try {
            [$series, $readings] = $sensors === [] ? [[], []] : $this->socket->statistics($connection, $sensors, $history);
            HouseReading::store($history->key, ['start' => $history->start->getTimestamp(), 'end' => $history->end->getTimestamp(), 'series' => $series, 'readings' => $readings]);
        } catch (HouseFailure $e) {
            HouseReading::failed($history->key, $e->reason);
        }
        HouseReading::query()->whereNotIn('key', [HouseReading::DEVICES, HouseReading::STATES, HouseReading::FORECAST])->whereNot('key', 'like', HouseDay::PREFIX.'%')->where('fetched_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}

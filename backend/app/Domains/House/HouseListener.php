<?php

namespace App\Domains\House;

/**
 * One round of the listener (ADR 0077): reads the devices (ADR 0080) when someone is watching, or
 * only the chosen sensor as long as Home Assistant has not listed them. After a failure it waits before the next call, and longest after a refused token, because Home Assistant can ban an address that
 * keeps trying. Saving the connection again clears that wait.
 */
final class HouseListener
{
    /** Seconds between two reads while the page is open. */
    public const int INTERVAL = 2;

    private const int WAIT_AFTER_FAILURE = 10;

    private const int WAIT_AFTER_REFUSAL = 300;

    public function __construct(private readonly HomeAssistantClient $client, private readonly HouseRefresh $refresh, private readonly HouseCommands $commands) {}

    /** @return int seconds to wait before the next round */
    public function round(): int
    {
        if (! HouseWatch::active()) {
            return self::INTERVAL;
        }
        $connection = HouseConnection::query()->select([...HouseConnection::STATUS_COLUMNS, 'token'])->first();
        if ($connection === null || self::waiting($connection)) {
            return self::INTERVAL;
        }
        $error = null;
        try {
            // A tap goes first; the list of devices can take a moment.
            $this->commands->send($connection);
            $devices = $this->refresh->devices($connection);
            if ($devices === null) {
                $value = $this->client->state($connection);
                HouseState::query()->updateOrCreate(['entity_id' => $connection->entity_id], [...$value, 'seen_at' => now()]);
            } else {
                $this->refresh->run($connection, $devices);
            }
        } catch (HouseFailure $e) {
            $error = $e->reason;
        }
        // Only the row that was read: a connection saved during the call has another id and keeps its own status.
        HouseConnection::query()->whereKey($connection->id)->update(['error' => $error, 'checked_at' => now()]);

        return self::INTERVAL;
    }

    private static function waiting(HouseConnection $connection): bool
    {
        if ($connection->error === null || $connection->checked_at === null) {
            return false;
        }
        $wait = $connection->error === 'unauthorized' ? self::WAIT_AFTER_REFUSAL : self::WAIT_AFTER_FAILURE;

        return $connection->checked_at->addSeconds($wait)->isFuture();
    }
}

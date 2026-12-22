<?php

namespace App\Domains\House;

/** The listener's side of the commands (ADR 0081): sends what is waiting and sees whether Home Assistant did it. */
final readonly class HouseCommands
{
    private const int CONFIRM_SECONDS = 15;

    public function __construct(private HomeAssistantClient $client) {}

    /**
     * @throws HouseFailure when Home Assistant refuses the token
     */
    public function send(HouseConnection $connection): void
    {
        foreach (HouseCommand::due()->select(['id', 'content'])->oldest('created_at')->limit(20)->get() as $command) {
            // Claimed before the call, so a crash in between never makes it run twice.
            $claimed = HouseCommand::due()->whereKey($command->id)->update(['status' => HouseCommand::SENT, 'sent_at' => now()]);
            $service = $command->content['service'] ?? null;
            $entity = $command->content['entity'] ?? null;
            if ($claimed !== 1 || ! is_string($service) || ! is_string($entity)) {
                continue;
            }
            $data = ['entity_id' => $entity];
            foreach (is_array($command->content['data'] ?? null) ? $command->content['data'] : [] as $key => $value) {
                $data[(string) $key] = $value;
            }
            try {
                $this->client->act($connection, $service, $data);
            } catch (HouseFailure $e) {
                // No answer does not mean that nothing happened: the next states tell.
                if ($e->reason !== 'unreachable') {
                    self::finish($command, HouseCommand::FAILED, $e->reason);
                }
                if ($e->reason === 'unauthorized') {
                    throw $e;
                }

                continue;
            }
            // A script has no state to wait for: that Home Assistant started it is all there is to know.
            if (($command->content['expect'] ?? []) === []) {
                self::finish($command, HouseCommand::DONE);
            }
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $states  read after the commands were sent
     */
    public function confirm(array $states): void
    {
        foreach (HouseCommand::query()->select(['id', 'content', 'sent_at'])->where('status', HouseCommand::SENT)->get() as $command) {
            $entity = $command->content['entity'] ?? null;
            $expect = is_array($command->content['expect'] ?? null) ? $command->content['expect'] : [];
            if ($expect !== [] && is_string($entity) && HouseControl::reached($expect, $states[$entity] ?? [])) {
                self::finish($command, HouseCommand::DONE);
            } elseif ($command->sent_at?->addSeconds(self::CONFIRM_SECONDS)->isPast() !== false) {
                self::finish($command, HouseCommand::FAILED, 'not_confirmed');
            }
        }
    }

    private static function finish(HouseCommand $command, string $status, ?string $error = null): void
    {
        HouseCommand::query()->whereKey($command->id)->update(['status' => $status, 'error' => $error]);
    }
}

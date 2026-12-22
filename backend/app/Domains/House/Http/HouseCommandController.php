<?php

namespace App\Domains\House\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\House\HouseCommand;
use App\Domains\House\HouseConnection;
use App\Domains\House\HouseControl;
use App\Domains\House\HouseDevices;
use App\Domains\House\HousePlacing;
use App\Domains\House\HouseReading;
use App\Domains\House\HouseWatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Hands a command to the listener (ADR 0081). It only says that the command is on its way: `commands` in the states tells
 * when Home Assistant has done it.
 */
final class HouseCommandController
{
    public function __invoke(StoreHouseCommandRequest $request, AuditLog $audit): JsonResponse
    {
        $id = $request->string('device')->toString();
        $action = $request->string('action')->toString();
        $device = HouseConnection::query()->exists() ? HouseDevices::current()?->controlled($id) : null;
        abort_if($device === null || ($device['picked'] && (HousePlacing::layout()[$id]['shown'] ?? false) !== true), 404);
        if ($device['control'] === HouseControl::CONFIRM && $request->input('confirmed') !== true) {
            throw ValidationException::withMessages(['confirmed' => __('house.confirm')]);
        }
        $states = HouseReading::named(HouseReading::STATES);
        $state = $states?->content[$device['entity']] ?? null;
        // Old values prove nothing about what is there now, so there is nothing to switch either.
        if ($states?->fetched_at?->addSeconds(HouseStatesController::LIVE_SECONDS)->isFuture() !== true || ! is_array($state) || in_array($state['state'] ?? null, ['unavailable', null], true)) {
            throw ValidationException::withMessages(['device' => __('house.unavailable')]);
        }
        $plan = HouseControl::plan($device['entity'], is_array($state['attributes'] ?? null) ? $state['attributes'] : [], $action, $request->input('value'));
        if ($plan === null) {
            throw ValidationException::withMessages(['value' => __('house.command')]);
        }
        HouseWatch::touch();
        $command = HouseCommand::queue($id, $action, $device['entity'], $plan);
        $user = $request->user()?->getAuthIdentifier();
        $audit->record('house.command', is_string($user) ? $user : null, ['device' => $id, 'action' => $action]);

        return new JsonResponse(['data' => $command->summary()], 202, ['Cache-Control' => 'no-store, private']);
    }
}

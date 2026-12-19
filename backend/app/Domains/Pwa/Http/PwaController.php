<?php

namespace App\Domains\Pwa\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mobile app (ADR 0053): what the signed-in user may open (`config`, for everyone with access) and the owner's
 * switches (`settings`, owner only through RestrictMembers; changes behind a password confirmation and audited).
 */
final class PwaController
{
    public function __construct(private readonly PwaSettings $settings) {}

    public function config(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $parts = $this->settings->visibleParts($user);

        return new JsonResponse(['data' => ['enabled' => $parts !== [], 'parts' => $parts]]);
    }

    public function show(): JsonResponse
    {
        $all = $this->settings->all();

        return new JsonResponse(['data' => ['enabled' => $all['enabled'], 'parts' => $all['parts']]]);
    }

    public function update(UpdatePwaSettingsRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        /** @var array<string, array{enabled: bool, roles: list<string>}> $parts */
        $parts = [];
        foreach (PwaPart::values() as $name) {
            /** @var array{enabled: bool, roles: list<string>} $row */
            $row = $request->validated("parts.$name");
            $parts[$name] = ['enabled' => (bool) $row['enabled'], 'roles' => $row['roles']];
        }

        DB::transaction(function () use ($request, $parts, $owner, $audit): void {
            $this->settings->set($request->boolean('enabled'), $parts, $owner->id);
            $audit->record('pwa.settings_changed', $owner->id, ['enabled' => $request->boolean('enabled')]);
        });
        $this->settings->forget();

        return $this->show();
    }
}

<?php

namespace App\Domains\Access\Http;

use App\Domains\Access\AccessConfig;
use App\Domains\Access\AccessSwitch;
use App\Domains\Access\RequireCloudflareAccess;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Shows and changes the Cloudflare Access switch (ADR 0027). Owner only (RestrictMembers), changes behind a password
 * confirmation and in the audit log. Switching on is only allowed when this very request came through Access with a
 * valid JWT; otherwise the owner would lock themselves out.
 */
final class AccessSwitchController
{
    public function __construct(private readonly AccessSwitch $switch) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => $this->payload()]);
    }

    public function update(UpdateAccessSwitchRequest $request, RequireCloudflareAccess $access, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $enabled = $request->boolean('enabled');
        if ($enabled === $this->switch->enabled()) {
            return new JsonResponse(['data' => $this->payload()]);
        }
        if ($enabled && ! $access->hasValidJwt($request)) {
            throw ValidationException::withMessages(['enabled' => __('access.cannot_enable')]);
        }

        $this->switch->set($enabled, $owner->id);
        $audit->record($enabled ? 'access.check_enabled' : 'access.check_disabled', $owner->id, []);

        return new JsonResponse(['data' => $this->payload()]);
    }

    /**
     * @return array{configured: bool, enabled: bool, through_access: bool, updated_at: string|null}
     */
    private function payload(): array
    {
        $state = $this->switch->state();
        $request = request();

        return [
            // The server has a team domain and audience (env); without them there is nothing to switch.
            'configured' => AccessConfig::valid(config()->string('access.team_domain'), config()->string('access.aud')),
            'enabled' => $state['enabled'],
            // This request carried an Access JWT: Access is still in front of the app.
            'through_access' => $request->headers->has('Cf-Access-Jwt-Assertion'),
            'updated_at' => $state['updated_at']?->utc()->toIso8601ZuluString(),
        ];
    }
}

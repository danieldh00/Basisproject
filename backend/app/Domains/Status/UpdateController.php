<?php

namespace App\Domains\Status;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * "Nu updaten" on Instellingen → Versie (ADR 0046). Owner only (RestrictMembers lists neither route name), starting
 * behind a recent password confirmation and in the audit log. The app only asks the host to update (SelfUpdate).
 */
final class UpdateController
{
    public function __construct(private readonly SelfUpdate $update) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => $this->payload()]);
    }

    public function store(UpdateRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        if (! $this->update->supported()) {
            return new JsonResponse(['message' => __('update.not_supported')], 409);
        }
        if ($this->update->busy()) {
            return new JsonResponse(['message' => __('update.busy')], 409);
        }
        // Only for a new version, or to retry after a failed run; otherwise the button would only make the server pull for nothing.
        $force = $request->boolean('force');
        $failed = ($this->update->run()['state'] ?? null) === 'mislukt';
        if (AppVersion::updateAvailable(AppVersion::latest()) !== true && ! ($force && $failed)) {
            return new JsonResponse(['message' => __('update.nothing_to_do')], 409);
        }

        $this->update->request($force && $failed);
        $audit->record('app.update_requested', $owner->id, ['version' => AppVersion::installed(), 'retry' => $force && $failed]);

        return new JsonResponse(['data' => $this->payload()], 202);
    }

    /**
     * @return array{supported: bool, pending: bool, run: array<string, string|null>|null}
     */
    private function payload(): array
    {
        return ['supported' => $this->update->supported(), 'pending' => $this->update->pending(), 'run' => $this->update->run()];
    }
}

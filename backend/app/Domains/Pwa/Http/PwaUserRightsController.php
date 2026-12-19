<?php

namespace App\Domains\Pwa\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Pwa\PwaSettings;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Per-user rights for the mobile app (ADR 0065), owner only through RestrictMembers. Per part a member follows the role
 * (the default), is always allowed or never allowed. Only members: the owner has everything, a builder gets no app and a
 * recipes account has a fixed scope. A change needs a recent password confirmation and is audited.
 */
final class PwaUserRightsController
{
    public function __construct(private readonly PwaSettings $settings) {}

    public function show(string $user): JsonResponse
    {
        return $this->answer($this->member($user));
    }

    public function update(UpdateUserRightsRequest $request, string $user, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $target = $this->member($user);
        /** @var array<string, string> $modes */
        $modes = $request->validated('parts');

        DB::transaction(function () use ($target, $modes, $owner, $audit): void {
            $this->settings->setUserOverrides($target->id, $modes, $owner->id);
            $audit->record('pwa.user_rights_changed', $owner->id, ['user_id' => $target->id]);
        });
        $this->settings->forget();

        return $this->answer($target);
    }

    private function member(string $id): User
    {
        $target = User::query()->select(['id', 'role', 'deleted_at'])->whereKey($id)->whereNull('deleted_at')->first();
        if ($target === null || $target->role !== UserRole::Member) {
            abort(404);
        }

        return $target;
    }

    private function answer(User $target): JsonResponse
    {
        return new JsonResponse(['data' => [
            'parts' => $this->settings->overridesOf($target),
            'role_allows' => $this->settings->roleAllows($target),
        ]]);
    }
}

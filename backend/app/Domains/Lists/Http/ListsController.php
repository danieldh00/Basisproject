<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\Cast;
use App\Domains\Lists\DefaultSharing;
use App\Domains\Lists\ListAccess;
use App\Domains\Lists\ListSnapshot;
use App\Domains\Lists\TodoList;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reading the lists and the settings that belong to a list (ADR 0073). Changes to items and list names go through
 * the write queue (`ListSyncController`); what is here needs a connection, like in the add-on it replaces.
 */
final class ListsController
{
    public function __construct(private readonly ListAccess $access, private readonly ListSnapshot $snapshot) {}

    public function content(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->snapshot->build($this->user($request))]);
    }

    /** The order of the lists on the overview, shared by everyone who sees them. Lists that are not mine are left alone. */
    public function order(ListOrderRequest $request): JsonResponse
    {
        $user = $this->user($request);
        /** @var list<string> $ids */
        $ids = $request->validated('ids');
        $visible = $this->access->lists($user)->whereIn('id', $ids)->pluck('id')->all();
        DB::transaction(function () use ($ids, $visible): void {
            foreach (array_values(array_filter($ids, static fn (string $id): bool => in_array($id, $visible, true))) as $position => $id) {
                TodoList::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    /** Both switches always travel together: a missing one would silently switch the other feature off (add-on pitfall 13). */
    public function settings(ListSettingsRequest $request, string $list): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        $found->update(['templates_enabled' => $request->boolean('templates_enabled'), 'stores_enabled' => $request->boolean('stores_enabled')]);

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    /** Who else sees the list. Only the dashboard owner shares lists; the answer is the full snapshot. */
    public function members(ListMembersRequest $request, string $list): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        /** @var list<string> $ids */
        $ids = $request->validated('user_ids');
        $allowed = $this->shareable($ids, $found->owner_id);
        DB::transaction(function () use ($found, $allowed): void {
            DB::table('list_members')->where('list_id', $found->id)->delete();
            $rows = [];
            foreach ($allowed as $id) {
                $rows[] = ['list_id' => $found->id, 'user_id' => $id, 'created_at' => now()];
            }
            DB::table('list_members')->insert($rows);
        });

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    /** Who sees all lists of the owner, new ones included (`DefaultSharing`); the answer is the full snapshot. */
    public function sharing(ListMembersRequest $request, DefaultSharing $sharing): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->isOwner(), 403);
        /** @var list<string> $ids */
        $ids = $request->validated('user_ids');
        $sharing->save($user, $this->shareable($ids, $user->id));

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    /** Accounts a list can be shared with: name and whether they get all lists; no builders and no blocked accounts. */
    public function people(Request $request, DefaultSharing $sharing): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->isOwner(), 403);
        $people = User::query()->select(['id', 'name'])->whereNull('blocked_at')->where('role', '!=', UserRole::Builder->value)->whereKeyNot($user->id)->orderBy('name')->get();

        $all = $sharing->userIds();

        return new JsonResponse(['data' => $people->map(static fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'all_lists' => in_array($u->id, $all, true)])->all()]);
    }

    /**
     * The ids a list may be shared with: no builders, no blocked accounts, not the owner of the list.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function shareable(array $ids, string $ownerId): array
    {
        $found = User::query()->whereIn('id', $ids)->whereNull('blocked_at')->where('role', '!=', UserRole::Builder->value)->where('id', '!=', $ownerId)->pluck('id')->all();

        return array_values(array_map(Cast::string(...), $found));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}

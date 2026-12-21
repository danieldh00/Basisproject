<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\ListSnapshot;
use App\Domains\Lists\ListSync;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** The offline write queue (ADR 0073): the batch, one result per mutation, and the new snapshot. */
final class ListSyncController
{
    public function __invoke(SyncRequest $request, ListSync $sync, ListSnapshot $snapshot): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        // Validated for shape in SyncRequest; each mutation type is validated field by field in ListWriter.
        /** @var list<array<string, mixed>> $mutations */
        $mutations = array_values((array) $request->input('mutations'));
        $results = $sync->apply($user, $mutations);

        return new JsonResponse(['results' => $results, 'data' => $snapshot->build($user)]);
    }
}

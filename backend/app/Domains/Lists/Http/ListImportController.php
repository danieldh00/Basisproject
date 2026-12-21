<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListImporter;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Import of the export of the Home Assistant add-on from the app (no artisan needed). Owner only; not in the member route lists. */
final class ListImportController
{
    public function __invoke(ListImportRequest $request, ListImporter $importer): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === UserRole::Owner, 403);
        $export = $request->validated('export');
        $report = $importer->import(Cast::map(is_array($export) ? $export : []), $user, $request->boolean('replace'));

        return new JsonResponse(['data' => ['report' => $report]]);
    }
}

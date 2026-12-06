<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Open changes of a source (pending, conflict, failed), oldest first: what still needs attention.
 */
final class ListChangesController
{
    private const int LIMIT = 200;

    public function __invoke(string $source): JsonResponse
    {
        $model = ExternalSource::findForApi($source);
        $changes = ExternalChange::query()->select(ExternalChange::COLUMNS)
            ->where('source_id', $model->id)->whereIn('status', ChangeStatus::open())
            ->orderBy('created_at')->limit(self::LIMIT)->get();
        $names = DB::table('external_collections')->where('source_id', $model->id)->pluck('name', 'id');

        return new JsonResponse(['data' => $changes->map(function (ExternalChange $change) use ($names): array {
            $name = $names->get($change->collection_id);

            return ChangeResource::make($change, is_string($name) ? $name : null);
        })->values()->all()]);
    }
}

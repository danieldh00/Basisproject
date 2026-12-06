<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\JsonResponse;

/**
 * One page of a collection's records plus the collection description, so the SPA renders table and form from it.
 */
final class ListRecordsController
{
    public function __invoke(ListRecordsRequest $request, string $source, string $collection): JsonResponse
    {
        $model = ExternalCollection::findActive(ExternalSource::findForApi($source)->id, $collection);
        $result = RecordQuery::run($model, $request->validated());
        $count = ExternalRecord::query()->where('collection_id', $model->id)->where('deleted', false)->count();

        return new JsonResponse([
            'data' => $result['records']->map(fn (ExternalRecord $record): array => RecordResource::make($record, $result['changes']->get($record->remote_id)))->values()->all(),
            'collection' => CollectionResource::make($model, $count),
            'meta' => [
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
                'last_page' => max(1, (int) ceil($result['total'] / $result['per_page'])),
            ],
        ]);
    }
}

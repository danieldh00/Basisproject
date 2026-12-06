<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeQueue;
use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends a failed change again. A conflict is retried against the newest mirrored version: the owner's change wins,
 * deliberately, after seeing the other version (the SPA shows both before offering this). The same checks as a new
 * change apply: the source must be on and the collection must still allow the action.
 */
final class RetryChangeController
{
    public function __invoke(Request $request, string $source, string $change, ChangeQueue $queue): JsonResponse
    {
        $model = OpenChange::find($source, $change);
        $collection = ExternalCollection::query()->whereKey($model->collection_id)->value('name');
        WritableCollection::find($source, is_string($collection) ? $collection : '', self::flag($model->action));
        $version = null;
        if ($model->status === ChangeStatus::Conflict && $model->action !== ChangeAction::Create) {
            $current = ExternalRecord::query()->where('collection_id', $model->collection_id)->where('remote_id', $model->remote_id)->value('remote_version');
            $version = is_numeric($current) ? (int) $current : null;
        }
        $queue->retry($model, $version, StoreSourceController::userId($request));

        return new JsonResponse(['data' => ChangeResource::make($model, is_string($collection) ? $collection : null)], 202);
    }

    private static function flag(ChangeAction $action): string
    {
        return match ($action) {
            ChangeAction::Create => 'creatable',
            ChangeAction::Update => 'writable',
            ChangeAction::Delete => 'deletable',
        };
    }
}

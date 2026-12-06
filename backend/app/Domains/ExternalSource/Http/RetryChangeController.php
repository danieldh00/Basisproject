<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeQueue;
use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalRecord;
use Illuminate\Http\JsonResponse;

/**
 * Sends a failed change again. A conflict is retried against the newest mirrored version: the owner's change wins,
 * deliberately, after seeing the other version (the SPA shows both before offering this).
 */
final class RetryChangeController
{
    public function __invoke(string $source, string $change, ChangeQueue $queue): JsonResponse
    {
        $model = OpenChange::find($source, $change);
        $version = null;
        if ($model->status === ChangeStatus::Conflict && $model->action !== ChangeAction::Create) {
            $current = ExternalRecord::query()->where('collection_id', $model->collection_id)->where('remote_id', $model->remote_id)->value('remote_version');
            $version = is_numeric($current) ? (int) $current : null;
        }
        $queue->retry($model, $version);

        return new JsonResponse(['data' => ChangeResource::make($model)], 202);
    }
}

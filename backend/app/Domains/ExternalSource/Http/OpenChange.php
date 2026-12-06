<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalSource;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Finds a change of a source that the owner may retry or dismiss: conflict, failed, or pending for so long that
 * its job must have died (the worker restarted). A fresh pending change is still on its way: 409.
 */
final class OpenChange
{
    private const int STUCK_MINUTES = 10;

    public static function find(string $source, string $change): ExternalChange
    {
        $model = ExternalChange::query()->select(ExternalChange::COLUMNS)
            ->where('source_id', ExternalSource::findForApi($source)->id)->findOrFail($change);
        $stuck = $model->status === ChangeStatus::Pending && $model->updated_at->lt(now()->subMinutes(self::STUCK_MINUTES));
        if (! in_array($model->status, [ChangeStatus::Conflict, ChangeStatus::Failed], true) && ! $stuck) {
            throw new ConflictHttpException(__('external_sources.change_busy'));
        }

        return $model;
    }
}

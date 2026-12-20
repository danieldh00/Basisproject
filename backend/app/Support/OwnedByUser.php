<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Makes a model private to one account (ADR 0069): with a signed-in user every query only sees their own rows and a new
 * row gets their id, so no controller, tool or catalog can forget the filter. Without a signed-in user (queue jobs and
 * console commands, which work on an id they were given) the scope does nothing and nothing is filled in.
 *
 * @mixin Model
 */
trait OwnedByUser
{
    public static function bootOwnedByUser(): void
    {
        static::addGlobalScope('owned', static function (Builder $query): void {
            $userId = Auth::id();
            if ($userId !== null) {
                $query->where($query->getModel()->getTable().'.user_id', $userId);
            }
        });

        static::creating(static function (Model $model): void {
            if ($model->getAttribute('user_id') === null && Auth::id() !== null) {
                $model->setAttribute('user_id', Auth::id());
            }
        });
    }
}

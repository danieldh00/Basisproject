<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lets the status follow the activity (ADR 0056): a project with a change in the last ACTIVE_DAYS days is
 * "active", a project that was active and went quiet becomes "on_hold". Activity is a change of the project
 * itself, of one of its tasks (made, edited, finished) or a commit or pull request on GitHub. Projects with
 * status_auto off (status set by hand), "done" projects and archived projects are never touched.
 * A planned or paused project only becomes active; it never goes back to planned.
 */
final class ProjectAutoStatus
{
    /** Days without any change after which an active project counts as paused. */
    public const int ACTIVE_DAYS = 14;

    /**
     * Writes the status of every project that follows the activity.
     *
     * @return int number of projects whose status changed
     */
    public function apply(CarbonImmutable $now): int
    {
        $since = $now->subDays(self::ACTIVE_DAYS);
        $recent = fn (): Builder => DB::table('projects as p')->whereNull('p.archived_at')->where('p.status_auto', true)
            ->where(fn (Builder $q) => $q
                ->where('p.updated_at', '>=', $since)
                ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('project_tasks as t')
                    ->whereColumn('t.project_id', 'p.id')->where('t.updated_at', '>=', $since))
                ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('project_github_activity as g')
                    ->whereColumn('g.project_id', 'p.id')
                    ->whereRaw("greatest((g.commits->0->>'at')::timestamptz, (g.pulls->0->>'at')::timestamptz) >= ?", [$since])));

        // A project that is on its way to active; "updated_at" stays as it is (an automatic change is no edit).
        $up = $recent()->whereIn('p.status', [ProjectStatus::Planned->value, ProjectStatus::OnHold->value])
            ->update(['status' => ProjectStatus::Active->value]);

        $quiet = DB::table('projects as p')->whereNull('p.archived_at')->where('p.status_auto', true)
            ->where('p.status', ProjectStatus::Active->value)
            ->whereNotIn('p.id', $recent()->select('p.id'))
            ->update(['status' => ProjectStatus::OnHold->value]);

        return $up + $quiet;
    }
}

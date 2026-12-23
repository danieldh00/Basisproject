<?php

namespace App\Domains\Report;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bundles the notices about questions and tests per person (ADR 0091), so thirty tasks in an afternoon are not thirty
 * mails. The first one goes out at once and opens a window; whatever follows within the window waits and goes out as one
 * notice when the window ends. That notice opens the next window. The lock on the user row keeps two queue jobs from
 * both being "the first".
 */
final class ReportNotices
{
    public const int WINDOW_MINUTES = 120;

    public function __construct(private readonly Reports $reports, private readonly ReportTasks $tasks) {}

    /** True: send it now. False: it is kept for the next bundle. */
    public function sendsNow(User $user, Report $report, NoticeKind $kind): bool
    {
        return DB::transaction(function () use ($user, $report, $kind): bool {
            $waiting = DB::table('report_notices')->where('user_id', $user->id);
            if ($this->windowIsOver($user->id) && ! $waiting->exists()) {
                $this->openWindow($user->id);

                return true;
            }
            DB::table('report_notices')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'report_id' => $report->id, 'kind' => $kind->value, 'created_at' => now(),
            ]);

            return false;
        });
    }

    /** Hands every bundle whose window is over to the queue. */
    public function release(): void
    {
        foreach (DB::table('report_notices')->distinct()->pluck('user_id') as $userId) {
            if (is_string($userId)) {
                $this->releaseFor($userId);
            }
        }
    }

    /**
     * What still waits for this person: a question that was answered or a test that was judged meanwhile drops out, just
     * like a project they no longer see.
     *
     * @param  list<array{report_id: string, kind: string}>  $items
     * @return Collection<int, array{report: Report, kind: NoticeKind}>
     */
    public function open(User $user, array $items): Collection
    {
        /** @var Collection<int, array{report: Report, kind: NoticeKind}> $open */
        $open = new Collection;
        if ($user->blocked_at !== null || $user->deleted_at !== null) {
            return $open;
        }
        // Read once for the whole list, not per task.
        $visible = $this->reports->visibleProjectIds($user);
        $testerOf = $this->tasks->testerProjectIds($user);
        $reports = Report::query()->select(Report::COLUMNS)->whereIn('id', array_column($items, 'report_id'))->get()->keyBy('id');
        foreach ($items as $item) {
            $report = $reports->get($item['report_id']);
            $kind = NoticeKind::from($item['kind']);
            if ($report === null || $report->status !== $kind->status() || ($visible !== null && ! in_array($report->project_id, $visible, true))) {
                continue;
            }
            if ($kind === NoticeKind::Testing && ($report->approved_at !== null || ! $this->reports->mayJudge($user, $report, $testerOf))) {
                continue;
            }
            $open->push(['report' => $report, 'kind' => $kind]);
        }

        return $open;
    }

    private function releaseFor(string $userId): void
    {
        DB::transaction(function () use ($userId): void {
            if (! $this->windowIsOver($userId)) {
                return;
            }
            $items = [];
            foreach (DB::table('report_notices')->where('user_id', $userId)->orderBy('created_at')->orderBy('id')->get(['report_id', 'kind']) as $row) {
                if (is_string($row->report_id) && is_string($row->kind)) {
                    $items[] = ['report_id' => $row->report_id, 'kind' => $row->kind];
                }
            }
            DB::table('report_notices')->where('user_id', $userId)->delete();
            $user = User::query()->select(SendReportBundle::USER_COLUMNS)->find($userId);
            if ($user === null || $this->open($user, $items)->isEmpty()) {
                return; // nothing left to say, so the next notice goes out at once
            }
            $this->openWindow($userId);
            DB::afterCommit(fn () => SendReportBundle::dispatch($userId, $items));
        });
    }

    /** Locks the user, so this and openWindow() are one step. Call inside a transaction. */
    private function windowIsOver(string $userId): bool
    {
        $last = User::query()->select(['id', 'report_notice_at'])->lockForUpdate()->find($userId)?->report_notice_at;

        return $last === null || $last->lessThanOrEqualTo(now()->subMinutes(self::WINDOW_MINUTES));
    }

    private function openWindow(string $userId): void
    {
        DB::table('users')->where('id', $userId)->update(['report_notice_at' => now()]);
    }
}

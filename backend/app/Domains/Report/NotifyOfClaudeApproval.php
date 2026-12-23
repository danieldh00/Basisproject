<?php

namespace App\Domains\Report;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells one person who may judge a request that Claude approved it (ADR 0094): push and mail on the same switches as "te
 * testen", bundled like those (ADR 0091). Read at send time: nothing is sent when the approval was withdrawn meanwhile.
 */
final class NotifyOfClaudeApproval implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** Set when this notice comes out of a bundle (ADR 0091): it waited already. */
    public bool $bundled = false;

    public function __construct(public readonly string $reportId, public readonly string $recipientId) {}

    public function handle(Reports $reports, ReportNotices $notices, ReportPush $push): void
    {
        $report = Report::query()->select(Report::COLUMNS)->find($this->reportId);
        if ($report === null || ! NoticeKind::Approved->stillHolds($report)) {
            return;
        }
        $user = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at', 'notify_questions'])->find($this->recipientId);
        if ($user === null || $user->blocked_at !== null || $user->deleted_at !== null || $user->role === UserRole::Builder) {
            return;
        }
        if (! $reports->canSeeProject($user, $report->project_id) || ! $reports->mayJudge($user, $report)) {
            return;
        }
        if (! $this->bundled && $this->attempts() <= 1 && ! $notices->sendsNow($user, $report, NoticeKind::Approved)) {
            return;
        }
        // Only on the first try: a retry is for the mail and must not make the phone buzz again.
        if ($this->attempts() <= 1) {
            try {
                $push->approvedByClaude($report, $user);
            } catch (Throwable $error) {
                Log::warning('Push voor akkoord door Claude mislukt', ['error' => $error::class]);
            }
        }
        if ($user->email === '' || ! $user->notify_questions) {
            return;
        }
        $comment = $report->approval_comment_id === null ? null : ReportComment::query()->whereKey($report->approval_comment_id)->value('body');
        $link = rtrim(config()->string('app.url'), '/').'/projecten/'.$report->project_id.'/melding/'.$report->id;

        Mail::to($user->email)->send(new ClaudeApprovalMail(
            $report->code,
            $report->title,
            $reports->approval($report)['approved_by'] ?? 'onbekend',
            is_string($comment) ? $comment : '',
            $link,
        ));
    }
}

<?php

namespace App\Domains\Report;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells one person who may test (the reporter, a tester of the project or the owner; ADR 0076) that a change is ready (ADR 0074): push to the app and a mail, on the same switches as
 * the open question. Read at send time: nothing is sent when it was judged or offered again meanwhile,
 * or when the person may no longer judge it.
 */
final class NotifyReporterOfTesting implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $uniqueFor = 300;

    /** Set when this notice comes out of a bundle (ADR 0091): it waited already. A plain default, so a job queued by the previous release still loads. */
    public bool $bundled = false;

    public function __construct(public readonly string $reportId, public readonly int $round, public readonly string $recipientId) {}

    public function uniqueId(): string
    {
        return $this->reportId.':'.$this->round.':'.$this->recipientId.($this->bundled ? ':bundled' : '');
    }

    public function handle(Reports $reports, ?ReportPush $push = null): void
    {
        $push ??= app(ReportPush::class);
        $report = Report::query()->select(Report::COLUMNS)->find($this->reportId);
        if ($report === null || $report->status !== ReportStatus::Testing || $report->test_round !== $this->round || $report->approved_at !== null) {
            return;
        }
        $user = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at', 'notify_questions'])->find($this->recipientId);
        if ($user === null || $user->blocked_at !== null || $user->deleted_at !== null || $user->role === UserRole::Builder) {
            return;
        }
        if (! $reports->canSeeProject($user, $report->project_id) || ! $reports->mayJudge($user, $report)) {
            return;
        }
        if (! $this->bundled && $this->attempts() <= 1 && ! app(ReportNotices::class)->sendsNow($user, $report, NoticeKind::Testing)) {
            return;
        }
        // Only on the first try: a retry is for the mail and must not make the phone buzz again.
        if ($this->attempts() <= 1) {
            try {
                $push->testing($report, $user);
            } catch (Throwable $error) {
                Log::warning('Push voor te testen mislukt', ['error' => $error::class]);
            }
        }
        if ($user->email === '' || ! $user->notify_questions) {
            return;
        }
        $link = rtrim(config()->string('app.url'), '/').'/projecten/'.$report->project_id.'/melding/'.$report->id;

        Mail::to($user->email)->send(new TestRequestMail($report->code, $report->title, $report->test_instructions ?? '', $report->test_url, $link));
    }
}

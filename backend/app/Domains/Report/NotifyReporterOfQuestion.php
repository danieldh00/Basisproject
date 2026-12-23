<?php

namespace App\Domains\Report;

use App\Domains\Microsoft\MicrosoftConnection;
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
 * Mails the reporter, and the owner when that is someone else, when a report goes to "vraag open" (ADR 0035, 0044), and pushes to the app (ADR 0053). Dispatched a minute late, so a builder who sets the
 * status first and writes the question right after still gets that question into the mail. Read at send time: when the
 * question was answered in the meantime, nothing is sent. Unique per report, so asking twice in a row mails once.
 */
final class NotifyReporterOfQuestion implements ShouldBeUnique, ShouldQueue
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

    /** @param  string|null  $recipientId  who to mail; null = the reporter (ADR 0035) */
    public function __construct(public readonly string $reportId, public readonly ?string $recipientId = null) {}

    public function uniqueId(): string
    {
        return $this->reportId.':'.($this->recipientId ?? '').($this->bundled ? ':bundled' : '');
    }

    public function handle(Reports $reports, ?ReportPush $push = null): void
    {
        $push ??= app(ReportPush::class);
        $report = Report::query()->select(Report::COLUMNS)->find($this->reportId);
        if ($report === null || $report->status !== ReportStatus::Question || ($report->reporter_id === null && $this->recipientId === null)) {
            return;
        }
        $reporter = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at', 'notify_questions'])->find($this->recipientId ?? $report->reporter_id);
        if ($reporter === null || $reporter->blocked_at !== null || $reporter->deleted_at !== null) {
            return;
        }
        if (! $reports->canSeeProject($reporter, $report->project_id)) {
            return;
        }
        if (! $this->bundled && $this->attempts() <= 1 && ! app(ReportNotices::class)->sendsNow($reporter, $report, NoticeKind::Question)) {
            return;
        }
        // Reads the question as the reporter sees it, also for the owner: the text is the same for everyone.
        $question = $reports->detail($report, $reporter)['open_question'] ?? null;
        $body = is_array($question) && is_string($question['body'] ?? null) ? $question['body'] : null;
        $askedBy = is_array($question) && is_string($question['asked_by'] ?? null) ? $question['asked_by'] : null;
        // Push (ADR 0053) is opt-in by subscribing in the app, so it does not follow the mail switch.
        // Only on the first try: a retry is for the mail and must not make the phone buzz again.
        if ($this->attempts() <= 1) {
            try {
                $push->question($report, $reporter, $body);
            } catch (Throwable $error) {
                Log::warning('Push voor open vraag mislukt', ['error' => $error::class]);
            }
        }
        if ($reporter->email === '' || ! $reporter->notify_questions) {
            return;
        }
        $link = rtrim(config()->string('app.url'), '/').'/projecten/'.$report->project_id.'/melding/'.$report->id;

        Mail::to($reporter->email)->send(new OpenQuestionMail($report->code, $report->title, $body, $askedBy, $link, MicrosoftConnection::verifiedMailbox() !== null));
    }
}

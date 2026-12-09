<?php

namespace App\Domains\Report;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Mails the reporter when a report goes to "vraag open" (ADR 0035). Dispatched a minute late, so a builder who sets the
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

    public function __construct(public readonly string $reportId) {}

    public function uniqueId(): string
    {
        return $this->reportId;
    }

    public function handle(Reports $reports): void
    {
        $report = Report::query()->select(Report::COLUMNS)->find($this->reportId);
        if ($report === null || $report->status !== ReportStatus::Question || $report->reporter_id === null) {
            return;
        }
        $reporter = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at'])->find($report->reporter_id);
        if ($reporter === null || $reporter->blocked_at !== null || $reporter->deleted_at !== null || $reporter->email === '') {
            return;
        }
        if (! $reports->canSeeProject($reporter, $report->project_id)) {
            return;
        }
        $question = $reports->detail($report, $reporter)['open_question'] ?? null;
        $body = is_array($question) && is_string($question['body'] ?? null) ? $question['body'] : null;
        $askedBy = is_array($question) && is_string($question['asked_by'] ?? null) ? $question['asked_by'] : null;
        $link = rtrim(config()->string('app.url'), '/').'/projecten/'.$report->project_id.'/taken/melding/'.$report->id;

        Mail::to($reporter->email)->send(new OpenQuestionMail($report->code, $report->title, $body, $askedBy, $link));
    }
}

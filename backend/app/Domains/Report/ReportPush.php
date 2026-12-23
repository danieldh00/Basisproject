<?php

namespace App\Domains\Report;

use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushTopic;
use App\Domains\Team\UserRole;
use App\Models\User;

/**
 * Push notifications for reports (ADR 0053), on top of the mails: a new report for the owner, and an open question for
 * whoever has to answer it, a test and a tag (ADR 0088). Who gets one is decided by the push part (Pwa) and by having a subscription; nobody else is
 * touched.
 */
class ReportPush
{
    public function __construct(private readonly PushNotifier $push) {}

    public function newReport(Report $report, User $filedBy): void
    {
        $owner = User::query()->select(['id', 'role', 'blocked_at'])->where('role', UserRole::Owner->value)->first();
        if ($owner === null || $owner->id === $filedBy->id) {
            return;
        }
        $this->push->notify($owner, PushTopic::NewReports, 'Nieuwe melding', $report->code.' · '.$report->title, '/meldingen/'.$report->id, 'report-'.$report->id);
    }

    public function testing(Report $report, User $recipient): void
    {
        $this->push->notify($recipient, PushTopic::Testing, 'Te testen', $report->code.' · '.$report->title, '/meldingen/'.$report->id, 'testing-'.$report->id);
    }

    /** The tag is per comment: a second tag on the same task is a new notification, not a replacement. */
    public function mention(Report $report, User $recipient, string $author, ReportComment $comment): void
    {
        $this->push->notify($recipient, PushTopic::Mentions, $author.' heeft je getagd', $report->code.' · '.$comment->body, '/meldingen/'.$report->id, 'mention-'.$comment->id);
    }

    public function question(Report $report, User $recipient, ?string $question): void
    {
        $this->push->notify($recipient, PushTopic::Questions, 'Open vraag', $report->code.' · '.($question ?? $report->title), '/meldingen/'.$report->id, 'question-'.$report->id);
    }
}

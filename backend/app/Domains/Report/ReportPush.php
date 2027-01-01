<?php

namespace App\Domains\Report;

use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushPreferences;
use App\Domains\Push\PushTopic;
use App\Domains\Team\UserRole;
use App\Models\User;
use App\Support\TextMarks;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Push notifications for reports (ADR 0053), on top of the mails: a new report for the owner, and an open question for
 * whoever has to answer it, a test and a tag (ADR 0088). Who gets one is decided by the push part (Pwa) and by having a subscription; nobody else is
 * touched.
 */
class ReportPush
{
    public function __construct(private readonly PushNotifier $push, private readonly PushPreferences $preferences) {}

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

    /** Claude approved it after its own test (ADR 0094); replaces an unread "Te testen" of the same task. */
    public function approvedByClaude(Report $report, User $recipient): void
    {
        $this->push->notify($recipient, PushTopic::Testing, 'Goedgekeurd door Claude', $report->code.' · '.$report->title, '/meldingen/'.$report->id, 'testing-'.$report->id);
    }

    /** The tag is per comment: a second tag on the same task is a new notification, not a replacement. */
    public function mention(Report $report, User $recipient, string $author, ReportComment $comment): void
    {
        $this->push->notify($recipient, PushTopic::Mentions, $author.' heeft je getagd', $report->code.' · '.TextMarks::plain($comment->body), '/meldingen/'.$report->id, 'mention-'.$comment->id);
    }

    public function question(Report $report, User $recipient, ?string $question): void
    {
        $this->push->notify($recipient, PushTopic::Questions, 'Open vraag', $report->code.' · '.($question === null ? $report->title : TextMarks::plain($question)), '/meldingen/'.$report->id, 'question-'.$report->id);
    }

    /**
     * One notification for everything that waited (ADR 0091), without the kinds this person switched off. Each bundle
     * has its own tag: a newer one does not silently replace one that was not read yet.
     *
     * @param  Collection<int, array{report: Report, kind: NoticeKind}>  $items
     */
    public function bundle(User $recipient, Collection $items): void
    {
        $kinds = array_filter(NoticeKind::cases(), fn (NoticeKind $kind): bool => $this->preferences->wants($recipient, $kind->topic()));
        $wanted = $items->filter(fn (array $item): bool => in_array($item['kind'], $kinds, true))->values();
        $first = $wanted->first();
        if ($first === null) {
            return;
        }
        $lines = $wanted->take(3)->map(fn (array $item): string => $item['report']->code.' · '.Str::limit($item['report']->title, 40))->all();
        if ($wanted->count() > 3) {
            $lines[] = 'en nog '.($wanted->count() - 3);
        }
        $title = ReportBundleMail::summary(array_values($wanted->map(fn (array $item): NoticeKind => $item['kind'])->all()));
        $path = $wanted->count() === 1 ? '/meldingen/'.$first['report']->id : '/meldingen';
        $this->push->notify($recipient, $first['kind']->topic(), $title, implode("\n", $lines), $path, 'bundle-'.now()->getTimestamp());
    }
}

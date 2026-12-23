<?php

namespace App\Domains\Report;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The conversation of a report: its lines (comments, status lines and side notes), its attachments, and the open question
 * that follows from those lines (ADR 0033). A writer first takes lock(), so the caps cannot race. Used through Reports.
 */
final class ReportThread
{
    /** Start of the conversation line of a new option; such a line is no status change for the open question. */
    public const OPTION_PREFIX = 'Optie ';

    /** Start of the conversation line of a screenshot added later (ADR 0040); no status change either. */
    public const SCREENSHOT_PREFIX = 'Schermafbeelding toegevoegd';

    /** Start of the conversation line when the reporter rewrites their report (ADR 0040); no status change either. */
    public const UPDATE_PREFIX = 'Melding aangepast';

    /** Start of the conversation line of an approval (ADR 0074); no status change either. */
    public const APPROVAL_PREFIX = 'Akkoord';

    /** A conversation line that is no status change: an option, a later screenshot or a rewritten report. */
    public static function isSideNote(string $body): bool
    {
        foreach ([self::OPTION_PREFIX, self::SCREENSHOT_PREFIX, self::UPDATE_PREFIX, self::APPROVAL_PREFIX] as $prefix) {
            if (str_starts_with($body, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** The conversation line of a status change: "Status: akkoord → vraag open." or "… (<note>).". */
    public static function statusLine(ReportStatus $from, ReportStatus $to, ?string $note): string
    {
        return 'Status: '.$from->label().' → '.$to->label().($note !== null && $note !== '' ? ' ('.$note.')' : '').'.';
    }

    /** Matches a statusLine() to this status; group 1 is the note, if any. */
    public static function statusLinePattern(ReportStatus $to): string
    {
        return '/→ '.preg_quote($to->label(), '/').'(?: \((.*)\))?\.$/su';
    }

    /**
     * The open question of a report (ADR 0033): the status line that put it on "vraag open", and the question itself,
     * which is the last comment of someone other than the reporter around that line (before it, back to the previous
     * status line, or after it). A builder asks either way: comment then status, or status then comment. Only options
     * and no comment = no text (the reporter chooses an option). A reason on the status line itself wins. Null when no question is open.
     *
     * @param  Collection<int, ReportComment>  $comments  the conversation, oldest first
     * @return array{asker: ReportComment, opener: ReportComment, comment: ReportComment|null, body: string|null}|null
     */
    public function openQuestion(Report $report, Collection $comments): ?array
    {
        if ($report->status !== ReportStatus::Question) {
            return null;
        }
        $lines = $comments->values();
        $pattern = self::statusLinePattern(ReportStatus::Question);
        $opened = null;
        $reason = null;
        foreach ($lines as $index => $line) {
            if ($line->kind === 'status' && preg_match($pattern, $line->body, $match) === 1) {
                $opened = $index;
                $reason = isset($match[1]) && $match[1] !== '' ? $match[1] : null;
            }
        }
        if ($opened === null) {
            return null;
        }
        if ($reason !== null) {
            // A reason given with the status change is the question itself.
            return ['asker' => $lines[$opened], 'opener' => $lines[$opened], 'comment' => null, 'body' => $reason];
        }
        $start = 0;
        foreach ($lines->slice(0, $opened)->reverse() as $index => $line) {
            if ($line->kind === 'status' && ! self::isSideNote($line->body)) {
                $start = $index + 1;
                break;
            }
        }
        $question = null;
        foreach ($lines->slice($start) as $line) {
            if ($line->kind === 'comment' && $line->user_id !== $report->reporter_id) {
                $question = $line;
            }
        }

        return ['asker' => $question ?? $lines[$opened], 'opener' => $lines[$opened], 'comment' => $question, 'body' => $question?->body];
    }

    /**
     * Whether a comment of this user answers the open question: the reporter always; the owner when someone else put
     * the report on "vraag open" (a builder asked; the owner's reply is the answer or decision).
     */
    public function answersQuestion(Report $report, User $user): bool
    {
        if ($user->id === $report->reporter_id) {
            return true;
        }
        if (! $user->isOwner()) {
            return false;
        }
        $pattern = self::statusLinePattern(ReportStatus::Question);
        $opener = ReportComment::query()->select(['user_id', 'body'])->where('report_id', $report->id)->where('kind', 'status')
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->first(static fn (ReportComment $line): bool => preg_match($pattern, $line->body) === 1);

        return $opener !== null && $opener->user_id !== $user->id;
    }

    public function lock(Report $report): Report
    {
        return Report::query()->select(Report::COLUMNS)->whereKey($report->id)->lockForUpdate()->firstOrFail();
    }

    /** Refuses a new comment once the report holds the maximum; call it with the report locked. */
    public function refuseWhenFull(Report $report): void
    {
        if (ReportComment::query()->where('report_id', $report->id)->where('kind', 'comment')->count() >= ReportComment::MAX_PER_REPORT) {
            throw new ReportException('too_many_comments', ['max' => ReportComment::MAX_PER_REPORT]);
        }
    }

    /** Every caller holds the row lock, so the count cannot race. */
    public function addComment(Report $report, User $user, string $kind, string $body, bool $capped = true, ?string $via = null): ReportComment
    {
        if ($capped && ReportComment::query()->where('report_id', $report->id)->count() >= ReportComment::MAX_LINES_PER_REPORT) {
            throw new ReportException('too_many_lines', ['max' => ReportComment::MAX_LINES_PER_REPORT]);
        }
        $comment = new ReportComment;
        $comment->report_id = $report->id;
        $comment->user_id = $user->id;
        $comment->kind = $kind;
        $comment->body = $body;
        $comment->via = $via ?? self::via($user);
        $comment->save();
        if ($kind === 'comment') {
            // The card shows the number without a count per task on every list; the row is locked by the caller.
            DB::table('project_tasks')->where('id', $report->id)->increment('comment_count');
        }

        return $comment;
    }

    /**
     * Where the user acts from: an access token (the OAuth connector, ADR 0019, or a builder token) means the AI
     * connection (MCP); the dashboard signs in with a session and has none (ADR 0033).
     */
    public static function via(User $user): string
    {
        return $user->currentAccessToken() !== null ? 'mcp' : 'dashboard';
    }

    /** A trimmed description of at most the column width, or null when empty. */
    public static function description(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : mb_substr($description, 0, ReportAttachment::MAX_DESCRIPTION);
    }

    /**
     * @param  array{mime: string, width: int, height: int, size: int, content: string}  $image
     */
    public function storeAttachment(Report $report, User $user, string $kind, ?string $label, ?string $title, ?string $artifactUrl, array $image): void
    {
        $attachment = new ReportAttachment;
        $attachment->report_id = $report->id;
        $attachment->user_id = $user->id;
        $attachment->kind = $kind;
        $attachment->label = $label;
        $attachment->title = $title;
        $attachment->artifact_url = $artifactUrl;
        $attachment->mime = $image['mime'];
        $attachment->width = $image['width'];
        $attachment->height = $image['height'];
        $attachment->size = $image['size'];
        $attachment->content = $image['content'];
        $attachment->save();
    }
}

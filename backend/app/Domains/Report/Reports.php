<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectWork;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The report workflow (ADR 0028), shared by the MCP tools and the Taken screen; every task is a report (ADR 0057). Every method takes the acting
 * user and only touches reports of projects that user may see: the owner sees all, a member or builder only the
 * projects shared with them. A refused rule throws ReportException; nothing is written then.
 *
 * Rules: a new report starts as accepted. Never back to accepted, except the owner reopening a final report and a
 * comment of the reporter on an open question. Building only from accepted, as one atomic update (two builders cannot both
 * pick it up). Done needs a version, rejected a reason; both are final. Each status change is also a comment.
 * Testing (ADR 0074) needs test instructions; the signed-in reporter, a tester of the project (ADR 0076) or the owner
 * approves or refuses it in the dashboard, and Claude may approve what it tested itself where the owner allows that
 * (ADR 0094). Any status change except to done drops the approval.
 *
 * This class is the one entry for other code. It files and changes reports itself; reading is in ReportReader, the status
 * rules in ReportStatusChanges and the conversation in ReportThread.
 */
final class Reports
{
    /** Fields the reporter may rewrite with update() (ADR 0040), as the keys of the input array. */
    public const UPDATABLE = ['type', 'priority', 'title', 'body', 'page', 'device'];

    public function __construct(
        private readonly ProjectWork $projects,
        private readonly ReportTasks $tasks,
        private readonly ReportMentions $mentions,
        private readonly ReportReader $reader,
        private readonly ReportStatusChanges $statuses,
        private readonly ReportThread $thread,
    ) {}

    /**
     * Ids of the projects the user may see, or null for every project (the owner).
     *
     * @return list<string>|null
     */
    public function visibleProjectIds(User $user): ?array
    {
        return $this->reader->visibleProjectIds($user);
    }

    /**
     * The projects the user may report on, as "PRJ-0003 Naam", for a "project not found" answer.
     *
     * @return list<string>
     */
    public function projectChoices(User $user): array
    {
        return $this->reader->projectChoices($user);
    }

    /** How many tasks still need work, in projects the user sees: the same tasks the Taken screen shows by default. */
    public function openCount(User $user): int
    {
        return $this->reader->openCount($user);
    }

    /**
     * How many open questions and tests wait for this user, in projects they still see (menu counter, ADR 0035, 0074).
     * A task nobody filed is tested by the owner; a tester gets every test of their projects (ADR 0076).
     */
    public function waitingCount(User $user): int
    {
        return $this->reader->waitingCount($user);
    }

    /** Whether the user may see the project; a project that is not shared counts as not existing (ADR 0026). */
    public function canSeeProject(User $user, string $projectId): bool
    {
        return $this->reader->canSeeProject($user, $projectId);
    }

    /** The report behind TAK-0001 or an id, if the user may see it. */
    public function find(User $user, string $reference): ?Report
    {
        return $this->reader->find($user, $reference);
    }

    /**
     * Reports of the visible projects, most recently changed first. An archived project only when asked for by id, and
     * never for a builder.
     *
     * @param  list<ReportStatus>  $statuses  empty = the open statuses
     * @return list<array<string, mixed>>
     */
    public function list(User $user, array $statuses, ?CarbonImmutable $since, ?string $projectId, int $limit = 100): array
    {
        return $this->reader->list($user, $statuses, $since, $projectId, $limit);
    }

    /**
     * One report with its conversation and the metadata of its images (not the images themselves).
     *
     * @return array<string, mixed>
     */
    public function detail(Report $report, User $viewer): array
    {
        return $this->reader->detail($report, $viewer);
    }

    /**
     * The images of a report, oldest first, with their raw bytes, within a byte budget: options go first (the reporter
     * chooses from them), then screenshots. What does not fit is counted in "skipped"; the detail still lists it.
     *
     * @return array{images: list<array{label: string|null, title: string|null, kind: string, mime: string, data: string}>, skipped: int}
     */
    public function images(Report $report, int $limit, int $maxBytes): array
    {
        return $this->reader->images($report, $limit, $maxBytes);
    }

    /**
     * The raw image of one attachment of a report, or null when it does not belong to that report.
     *
     * @return array{mime: string, data: string}|null
     */
    public function image(Report $report, string $attachmentId): ?array
    {
        return $this->reader->image($report, $attachmentId);
    }

    /**
     * Files a new report as the user (owner or member). Screenshots are already cleaned by ReportImage; each may carry a
     * short description of what it shows (ADR 0040).
     *
     * @param  array{type: string, priority: string, title: string, body: string, page: ?string, device: ?string}  $data
     * @param  list<array{mime: string, width: int, height: int, size: int, content: string, description?: string|null}>  $screenshots
     */
    public function create(User $user, string $projectId, array $data, array $screenshots): Report
    {
        $this->refuseBuilder($user);
        if (! $this->reader->canSeeProject($user, $projectId)) {
            throw new ReportException('project_not_found');
        }
        if (count($screenshots) > ReportAttachment::MAX_SCREENSHOTS) {
            throw new ReportException('too_many_screenshots', ['max' => ReportAttachment::MAX_SCREENSHOTS]);
        }

        return DB::transaction(function () use ($user, $projectId, $data, $screenshots): Report {
            // Lock the project row: the cap below holds also for parallel calls. An archived project takes no reports.
            if (! $this->projects->lockActive($projectId)) {
                throw new ReportException('project_not_found');
            }
            if (Report::query()->where('project_id', $projectId)->whereIn('status', ReportStatus::OPEN)->count() >= Report::MAX_OPEN_PER_PROJECT) {
                throw new ReportException('too_many_open', ['max' => Report::MAX_OPEN_PER_PROJECT]);
            }

            $report = new Report;
            $report->project_id = $projectId;
            $report->reporter_id = $user->id;
            $report->type = $data['type'];
            $report->priority = $data['priority'];
            $report->title = $data['title'];
            $report->body = $data['body'];
            $report->page = $data['page'];
            $report->device = $data['device'];
            $report->status = ReportStatus::Accepted;
            $position = $this->projects->nextBoardPosition($projectId);
            if ($position === null) {
                throw new ReportException('too_many_open', ['max' => Report::MAX_OPEN_PER_PROJECT]);
            }
            $report->position = $position;
            $this->tasks->applyBoard($report);
            $report->save();
            foreach ($screenshots as $image) {
                $this->thread->storeAttachment($report, $user, 'screenshot', null, ReportThread::description($image['description'] ?? null), null, $image);
            }
            // Read back: the code (TAK-0001) comes from the identity column the database filled in.
            $stored = Report::query()->select(Report::COLUMNS)->findOrFail($report->id);
            // Push to the owner's phone (ADR 0053), after the commit and best effort: a push problem never fails a report.
            DB::afterCommit(static function () use ($stored, $user): void {
                try {
                    app(ReportPush::class)->newReport($stored, $user);
                } catch (Throwable $error) {
                    Log::warning('Push voor nieuwe melding mislukt', ['error' => $error::class]);
                }
            });

            return $stored;
        });
    }

    /**
     * Adds a comment, also on a closed report (on purpose: "still broken" after done stays possible; the owner reopens).
     * A comment of the reporter on an open question puts the report back to accepted: the question has been answered.
     * So does a comment of the owner on a question a builder asked: the owner decides, the builder goes on (ADR 0041).
     * Everyone tagged with @name gets a push and a mail (ADR 0088).
     * `$via` is where the line came from; null = derived from the user (`mail` is the reply by e-mail, ADR 0045).
     */
    public function comment(User $user, Report $report, string $body, ?string $via = null): Report
    {
        return DB::transaction(function () use ($user, $report, $body, $via): Report {
            $locked = $this->thread->lock($report);
            $this->thread->refuseWhenFull($locked);
            $comment = $this->thread->addComment($locked, $user, 'comment', $body, true, $via);
            $this->notifyMentioned($locked, $user, $comment);
            // The reporter's answer ends the question, and so does the owner's answer or decision on a question a
            // builder asked. A remark of another member does not, and neither does the owner working as builder: asking
            // the question as a comment right after their own "vraag open" must not close it.
            if ($locked->status === ReportStatus::Question && $this->thread->answersQuestion($locked, $user)) {
                $this->statuses->changeStatus($locked, $user, ReportStatus::Accepted, null);
            }
            $locked->touch();

            return $locked;
        });
    }

    /**
     * Adds a mockup option (next free letter) as a builder or the owner and puts the report on "vraag open": the reporter
     * chooses.
     *
     * @param  array{mime: string, width: int, height: int, size: int, content: string}  $image
     */
    public function addOption(User $user, Report $report, string $title, array $image, ?string $artifactUrl): string
    {
        if ($user->role === UserRole::Member) {
            throw new ReportException('status_not_allowed');
        }

        return DB::transaction(function () use ($user, $report, $title, $image, $artifactUrl): string {
            $locked = $this->thread->lock($report);
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            $count = ReportAttachment::query()->where('report_id', $locked->id)->where('kind', 'option')->count();
            if ($count >= ReportAttachment::MAX_OPTIONS) {
                throw new ReportException('too_many_options', ['max' => ReportAttachment::MAX_OPTIONS]);
            }
            $label = 'ABCDEFGH'[$count];
            $this->thread->storeAttachment($locked, $user, 'option', $label, $title, $artifactUrl, $image);
            $this->thread->addComment($locked, $user, 'status', ReportThread::OPTION_PREFIX.$label.' toegevoegd: '.$title.'.');
            if ($locked->status !== ReportStatus::Question) {
                $this->statuses->changeStatus($locked, $user, ReportStatus::Question, null);
            }
            $locked->touch();

            return $label;
        });
    }

    /**
     * The reporter (or the owner) adds a screenshot to a report afterwards (ADR 0040), as long as it is not done or
     * rejected. The status stays as it is; a line in the conversation says what was added, so a builder notices it.
     *
     * @param  array{mime: string, width: int, height: int, size: int, content: string}  $image
     */
    public function addScreenshot(User $user, Report $report, array $image, ?string $description): Report
    {
        return DB::transaction(function () use ($user, $report, $image, $description): Report {
            $locked = $this->thread->lock($report);
            if ($user->id !== $locked->reporter_id && ! $user->isOwner()) {
                throw new ReportException('reporter_only');
            }
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            $count = ReportAttachment::query()->where('report_id', $locked->id)->where('kind', 'screenshot')->count();
            if ($count >= ReportAttachment::MAX_SCREENSHOTS) {
                throw new ReportException('too_many_screenshots', ['max' => ReportAttachment::MAX_SCREENSHOTS]);
            }
            $description = ReportThread::description($description);
            $this->thread->addComment($locked, $user, 'status', ReportThread::SCREENSHOT_PREFIX.($description !== null ? ': '.$description : '').'.');
            $this->thread->storeAttachment($locked, $user, 'screenshot', null, $description, null, $image);
            $locked->touch();

            return $locked;
        });
    }

    /**
     * The reporter (or the owner) rewrites their report (ADR 0040): what was unclear goes into the report itself, not
     * only into a reply. Only the given fields change; not once it is done or rejected. The status stays; a line in the
     * conversation names the changed fields.
     *
     * @param  array<string, string|null>  $changes  keys from UPDATABLE, values already validated
     */
    public function update(User $user, Report $report, array $changes): Report
    {
        return DB::transaction(function () use ($user, $report, $changes): Report {
            $locked = $this->thread->lock($report);
            if ($user->id !== $locked->reporter_id && ! $user->isOwner()) {
                throw new ReportException('reporter_only');
            }
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            if (array_intersect(['title', 'body'], array_keys($changes)) !== []) {
                $this->statuses->refuseGithub($locked);
            }
            $names = ['type' => 'soort', 'priority' => 'prioriteit', 'title' => 'titel', 'body' => 'beschrijving', 'page' => 'pagina', 'device' => 'apparaat'];
            $changed = [];
            foreach (self::UPDATABLE as $field) {
                if (! array_key_exists($field, $changes) || $locked->{$field} === $changes[$field]) {
                    continue;
                }
                if (in_array($field, ['type', 'priority', 'title', 'body'], true) && ($changes[$field] === null || $changes[$field] === '')) {
                    continue; // required fields are never emptied
                }
                $locked->{$field} = $changes[$field];
                $changed[] = $names[$field];
            }
            if ($changed === []) {
                throw new ReportException('nothing_changed');
            }
            $this->thread->addComment($locked, $user, 'status', ReportThread::UPDATE_PREFIX.': '.implode(', ', $changed).'.');
            $locked->save();

            return $locked;
        });
    }

    /**
     * The reporter (or the owner) picks a mockup option in the dashboard: one comment "Ik kies optie B: …" and the open
     * question goes back to accepted, in one transaction.
     */
    public function chooseOption(User $user, Report $report, string $attachmentId): Report
    {
        return DB::transaction(function () use ($user, $report, $attachmentId): Report {
            $locked = $this->thread->lock($report);
            if ($user->id !== $locked->reporter_id && ! $user->isOwner()) {
                throw new ReportException('choose_not_allowed');
            }
            if ($locked->status !== ReportStatus::Question) {
                throw new ReportException('no_open_question');
            }
            $option = ReportAttachment::query()->select(['label', 'title'])->where('report_id', $locked->id)
                ->where('kind', 'option')->whereKey($attachmentId)->first();
            if ($option === null) {
                throw new ReportException('option_not_found');
            }
            $this->thread->refuseWhenFull($locked);
            $this->thread->addComment($locked, $user, 'comment', 'Ik kies optie '.$option->label.': '.$option->title.'.');
            $this->statuses->changeStatus($locked, $user, ReportStatus::Accepted, null);
            $locked->save();

            return $locked;
        });
    }

    /** One job per tagged person, after the commit; tagging yourself does nothing. */
    private function notifyMentioned(Report $report, User $author, ReportComment $comment): void
    {
        if (! str_contains($comment->body, '@')) {
            return;
        }
        $commentId = $comment->id;
        foreach (ReportMentions::userIds($comment->body, $this->mentions->people($report->project_id)) as $userId) {
            if ($userId !== $author->id) {
                DB::afterCommit(static fn () => NotifyMentioned::dispatch($commentId, $userId));
            }
        }
    }

    private function refuseBuilder(User $user): void
    {
        if ($user->role === UserRole::Builder) {
            throw new ReportException('builder_cannot_report');
        }
    }

    /**
     * Changes the status as a builder or the owner. Members change a status only by answering (comment).
     *
     * @param  array{instructions: ?string, url: ?string}|null  $test  required to set "te testen" (ADR 0074); calling it
     *                                                                 again replaces the instructions and drops an approval
     */
    public function setStatus(User $user, Report $report, ReportStatus $to, ?string $version, ?string $reason, ?array $test = null): Report
    {
        return $this->statuses->setStatus($user, $report, $to, $version, $reason, $test);
    }

    /**
     * Links a pull request (number or github.com URL) and moves accepted, open question or building to PR open. The
     * PR itself shows the build went on, so an open question is closed by linking (the status line says so).
     */
    public function linkPr(User $user, Report $report, int $number, ?string $url): Report
    {
        return $this->statuses->linkPr($user, $report, $number, $url);
    }

    /**
     * "Akkoord" (ADR 0074): the reporter, a tester or the owner tried the change out in the dashboard and it is good. Stores who and
     * when; the task stays "te testen" (approved, waiting for release) until a builder sets it to done.
     *
     * @param  int  $round  the test round the person looked at; a newer build refuses the verdict
     */
    public function approve(User $user, Report $report, int $round): Report
    {
        return $this->statuses->approve($user, $report, $round);
    }

    /**
     * Claude approves a request it tested itself (ADR 0094), with its test report as a comment. Same approval as the button.
     *
     * @return array{report: Report, new: bool} new is false when it was approved already; nothing changed then
     */
    public function approveThroughMcp(User $user, Report $report, string $testReport, string $notTested, ?string $commit, ?int $round): array
    {
        return $this->statuses->approveThroughMcp($user, $report, $testReport, $notTested, $commit, $round);
    }

    /** The owner or a tester takes an approval back in the dashboard, until the task is done (ADR 0094). */
    public function withdrawApproval(User $user, Report $report): Report
    {
        return $this->statuses->withdrawApproval($user, $report);
    }

    /** Whether to offer this user "Akkoord intrekken" now. */
    public function mayWithdraw(User $user, Report $report): bool
    {
        return $report->status === ReportStatus::Testing && $report->approved_at !== null && $this->statuses->mayWithdraw($user, $report);
    }

    /**
     * The approval as every answer shows it, or null when there is none to show.
     *
     * @return array<string, string|null>|null
     */
    public function approval(Report $report): ?array
    {
        return $this->reader->approvalOf($report);
    }

    /**
     * "Niet goed" (ADR 0074): the reason becomes a comment and the task goes back to accepted with high priority, so a
     * builder picks it up again. Also possible after an approval, as long as it is not done.
     */
    public function refuseTest(User $user, Report $report, int $round, string $reason): Report
    {
        return $this->statuses->refuseTest($user, $report, $round, $reason);
    }

    /**
     * Who may approve or refuse this task: the owner, or a member who filed it or is tester of its project (ADR 0076);
     * never a builder. Says nothing about the connection: the buttons refuse every token.
     *
     * @param  list<string>|null  $testerOf  the user's tester projects, when the caller has them already (a list of tasks)
     */
    public function mayJudge(User $user, Report $report, ?array $testerOf = null): bool
    {
        return $this->statuses->mayJudge($user, $report, $testerOf);
    }
}

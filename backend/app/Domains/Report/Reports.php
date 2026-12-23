<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectMembers;
use App\Domains\Project\ProjectWork;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The report workflow (ADR 0028), shared by the MCP tools and the Taken screen; every task is a report (ADR 0057). Every method takes the acting
 * user and only touches reports of projects that user may see: the owner sees all, a member or builder only the
 * projects shared with them. A refused rule throws ReportException; nothing is written then.
 *
 * Rules: a new report starts as accepted. Never back to accepted, except the owner reopening a final report and a
 * comment of the reporter on an open question. Building only from accepted, as one atomic update (two builders cannot both
 * pick it up). Done needs a version, rejected a reason; both are final. Each status change is also a comment.
 * Testing (ADR 0074) needs test instructions; only the signed-in reporter, a tester of the project (ADR 0076) or the
 * owner approves or refuses it, in the dashboard. Any status change except to done drops the approval.
 */
final class Reports
{
    /** Start of the conversation line of a new option; such a line is no status change for the open question. */
    public const OPTION_PREFIX = 'Optie ';

    /** Start of the conversation line of a screenshot added later (ADR 0040); no status change either. */
    public const SCREENSHOT_PREFIX = 'Schermafbeelding toegevoegd';

    /** Start of the conversation line when the reporter rewrites their report (ADR 0040); no status change either. */
    public const UPDATE_PREFIX = 'Melding aangepast';

    /** Start of the conversation line of an approval (ADR 0074); no status change either. */
    public const APPROVAL_PREFIX = 'Akkoord';

    /** Fields the reporter may rewrite with update() (ADR 0040), as the keys of the input array. */
    public const UPDATABLE = ['type', 'priority', 'title', 'body', 'page', 'device'];

    public function __construct(
        private readonly ProjectMembers $members,
        private readonly ProjectWork $projects,
        private readonly ReportTasks $tasks,
        private readonly ReportMentions $mentions,
    ) {}

    /**
     * Ids of the projects the user may see, or null for every project (the owner).
     *
     * @return list<string>|null
     */
    public function visibleProjectIds(User $user): ?array
    {
        return $user->isOwner() ? null : $this->members->projectIdsOf($user->id);
    }

    /**
     * The projects the user may report on, as "PRJ-0003 Naam", for a "project not found" answer.
     *
     * @return list<string>
     */
    public function projectChoices(User $user): array
    {
        return $this->projects->choices($this->visibleProjectIds($user));
    }

    /** How many tasks still need work, in projects the user sees: the same tasks the Taken screen shows by default. */
    public function openCount(User $user): int
    {
        $query = Report::query()->whereIn('status', ReportStatus::OPEN)->whereNotIn('project_id', $this->projects->archivedIds());
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }

        return $query->count();
    }

    /**
     * How many open questions and tests wait for this user, in projects they still see (menu counter, ADR 0035, 0074).
     * A task nobody filed is tested by the owner; a tester gets every test of their projects (ADR 0076).
     */
    public function waitingCount(User $user): int
    {
        $testerOf = $this->tasks->testerProjectIds($user);
        $query = Report::query()->whereNotIn('project_id', $this->projects->archivedIds())->where(static function (Builder $any) use ($user, $testerOf): void {
            $any->where(static fn (Builder $asked) => $asked->where('status', ReportStatus::Question->value)->where('reporter_id', $user->id))
                ->orWhere(static function (Builder $test) use ($user, $testerOf): void {
                    $test->where('status', ReportStatus::Testing->value)->whereNull('approved_at')
                        ->where(static function (Builder $tester) use ($user, $testerOf): void {
                            $tester->where('reporter_id', $user->id)->orWhereIn('project_id', $testerOf);
                            if ($user->isOwner()) {
                                $tester->orWhereNull('reporter_id');
                            }
                        });
                });
        });
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }

        return $query->count();
    }

    /** Whether the user may see the project; a project that is not shared counts as not existing (ADR 0026). */
    public function canSeeProject(User $user, string $projectId): bool
    {
        $projects = $this->visibleProjectIds($user);

        return $projects === null || in_array($projectId, $projects, true);
    }

    /** The report behind TAK-0001 or an id, if the user may see it. */
    public function find(User $user, string $reference): ?Report
    {
        $reference = trim($reference);
        $query = Report::query()->select(Report::COLUMNS);
        if (preg_match('/^TAK-(\d{1,9})$/i', $reference, $match) === 1) {
            $query->where('number', (int) $match[1]);
        } elseif (Str::isUuid($reference)) {
            $query->whereKey(strtolower($reference));
        } else {
            return null;
        }
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }
        // Reading back stays possible for people; for a builder a stopped project has no work.
        if ($user->role === UserRole::Builder) {
            $query->whereNotIn('project_id', $this->projects->archivedIds());
        }

        return $query->first();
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
        $values = $statuses === [] ? ReportStatus::OPEN : array_map(static fn (ReportStatus $status): string => $status->value, $statuses);
        $query = Report::query()->select(Report::COLUMNS)->whereIn('status', $values);
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }
        if ($projectId !== null) {
            $query->where('project_id', $projectId);
        }
        if ($projectId === null || $user->role === UserRole::Builder) {
            $query->whereNotIn('project_id', $this->projects->archivedIds());
        }
        if ($since !== null) {
            $query->where('updated_at', '>', $since);
        }
        $reports = $query->orderByDesc('updated_at')->orderByDesc('number')->limit($limit)->get();

        $codes = $this->projectCodes($reports->pluck('project_id')->unique()->values()->all());
        $comments = ReportComment::query()->selectRaw('report_id, count(*) as total')->whereIn('report_id', $reports->pluck('id'))
            ->where('kind', 'comment')->groupBy('report_id')->pluck('total', 'report_id');

        $reporters = User::query()->whereIn('id', $reports->pluck('reporter_id')->merge($reports->pluck('approved_by'))->filter()->unique()->values())->pluck('name', 'id');

        $testerOf = $this->tasks->testerProjectIds($user);

        return array_values($reports->map(function (Report $report) use ($codes, $comments, $user, $reporters, $testerOf): array {
            $count = $comments[$report->id] ?? 0;
            $reporter = $report->reporter_id === null ? null : ($reporters[$report->reporter_id] ?? null);

            $approver = $report->approved_by === null ? null : ($reporters[$report->approved_by] ?? null);

            return [
                ...$this->summary($report, $codes),
                'approval' => self::approval($report, is_string($approver) ? $approver : null),
                'comments' => is_numeric($count) ? (int) $count : 0,
                'mine' => $report->reporter_id === $user->id,
                'reporter' => is_string($reporter) ? $reporter : null,
                'waiting_on' => self::waitingOn($report, $user, $testerOf),
            ];
        })->all());
    }

    /**
     * One report with its conversation and the metadata of its images (not the images themselves).
     *
     * @return array<string, mixed>
     */
    public function detail(Report $report, User $viewer): array
    {
        $comments = ReportComment::query()->select(ReportComment::COLUMNS)->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->get();
        $attachments = ReportAttachment::query()->select(ReportAttachment::META_COLUMNS)->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->get();
        $userIds = $comments->pluck('user_id')->merge($attachments->pluck('user_id'))->push($report->reporter_id)->push($report->approved_by)->filter()->unique()->values();
        $users = User::query()->select(['id', 'name', 'role'])->whereIn('id', $userIds)->get()->keyBy('id');
        $name = static fn (?string $id): ?string => $id === null ? null : $users->get($id)?->name;
        $role = static fn (?string $id): ?string => $id === null ? null : $users->get($id)?->role->value;
        $question = $this->openQuestion($report, $comments);
        $people = $this->mentions->people($report->project_id);

        return [
            ...$this->summary($report, $this->projectCodes([$report->project_id])),
            'body' => $report->body,
            'test' => $report->status !== ReportStatus::Testing ? null : [
                'url' => $report->test_url,
                'instructions' => $report->test_instructions,
                'round' => $report->test_round,
            ],
            'approval' => self::approval($report, $name($report->approved_by)),
            'reporter' => $name($report->reporter_id),
            'mine' => $report->reporter_id === $viewer->id,
            'waiting_on' => self::waitingOn($report, $viewer, $this->tasks->testerProjectIds($viewer)),
            'task_id' => $this->tasks->taskIdOf($report),
            'open_question' => $question === null ? null : [
                'body' => $question['body'],
                'asked_by' => $name($question['asker']->user_id),
                'asked_by_role' => $role($question['asker']->user_id),
                'via' => $question['asker']->via,
                'asked_at' => $question['asker']->created_at->toIso8601String(),
                // The owner's reply also answers a question someone else (a builder) opened (ADR 0041).
                'owner_answers' => $role($question['opener']->user_id) !== UserRole::Owner->value,
            ],
            // Who can be tagged with @name in a comment (ADR 0088). Names only.
            'people' => $people->map(static fn (User $person): array => ['name' => $person->name, 'you' => $person->id === $viewer->id])->values()->all(),
            'comments' => $comments->map(static fn (ReportComment $comment): array => [
                'id' => $comment->id,
                'kind' => $comment->kind,
                'author' => $name($comment->user_id),
                'author_role' => $role($comment->user_id),
                'via' => $comment->via,
                'body' => $comment->body,
                'mentions' => $comment->kind === 'comment' ? ReportMentions::tags($comment->body, $people) : [],
                'created_at' => $comment->created_at->toIso8601String(),
            ])->values()->all(),
            'attachments' => $attachments->map(static fn (ReportAttachment $attachment): array => [
                'id' => $attachment->id,
                'kind' => $attachment->kind,
                'label' => $attachment->label,
                'title' => $attachment->title,
                'artifact_url' => $attachment->artifact_url,
                'mime' => $attachment->mime,
                'width' => $attachment->width,
                'height' => $attachment->height,
                'author' => $name($attachment->user_id),
                'created_at' => $attachment->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Who has to act on an open question: `you` when the viewer filed the report (they answer), `reporter` for everyone
     * else. Null when no question is open (ADR 0033) and for a task nobody filed: its "vraag open" is the owner's own
     * "wacht" column, not a question to someone (ADR 0057). A task to test (ADR 0074) waits for its reporter until it is
     * approved; without reporter it waits for the owner. For a tester of the project (ADR 0076) it is always `you`.
     *
     * @param  list<string>  $testerOf  ids of the projects the viewer is tester of (ReportTasks::testerProjectIds)
     */
    public static function waitingOn(Report $report, User $viewer, array $testerOf): ?string
    {
        if ($report->status === ReportStatus::Testing) {
            if ($report->approved_at !== null) {
                return null;
            }
            if (in_array($report->project_id, $testerOf, true)) {
                return 'you';
            }
            if ($report->reporter_id === null) {
                return $viewer->isOwner() ? 'you' : null;
            }

            return $report->reporter_id === $viewer->id ? 'you' : 'reporter';
        }
        if ($report->status !== ReportStatus::Question || $report->reporter_id === null) {
            return null;
        }

        return $report->reporter_id === $viewer->id ? 'you' : 'reporter';
    }

    /**
     * The approval of a task to test (ADR 0074): waiting or approved, with who and when. Null for a task that is not in
     * testing and was never approved.
     *
     * @return array{state: string, approved_by: string|null, approved_at: string|null}|null
     */
    private static function approval(Report $report, ?string $approver): ?array
    {
        if ($report->approved_at === null && $report->status !== ReportStatus::Testing) {
            return null;
        }

        return [
            'state' => $report->approved_at === null ? 'waiting' : 'approved',
            'approved_by' => $approver,
            'approved_at' => $report->approved_at?->toIso8601String(),
        ];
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
    private function openQuestion(Report $report, Collection $comments): ?array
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
    private function answersQuestion(Report $report, User $user): bool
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

    /**
     * The images of a report, oldest first, with their raw bytes, within a byte budget: options go first (the reporter
     * chooses from them), then screenshots. What does not fit is counted in "skipped"; the detail still lists it.
     *
     * @return array{images: list<array{label: string|null, title: string|null, kind: string, mime: string, data: string}>, skipped: int}
     */
    public function images(Report $report, int $limit, int $maxBytes): array
    {
        $all = ReportAttachment::query()->select(['id', 'kind', 'size'])->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->limit($limit)->get();
        $chosen = [];
        $budget = $maxBytes;
        foreach ($all->sortBy(static fn (ReportAttachment $attachment): int => $attachment->kind === 'option' ? 0 : 1) as $attachment) {
            if ($attachment->size <= $budget) {
                $chosen[] = $attachment->id;
                $budget -= $attachment->size;
            }
        }

        $images = ReportAttachment::query()->select(['kind', 'label', 'title', 'mime', 'content'])->whereIn('id', $chosen)
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (ReportAttachment $attachment): array => [
                'label' => $attachment->label,
                'title' => $attachment->title,
                'kind' => $attachment->kind,
                'mime' => $attachment->mime,
                'data' => (string) base64_decode($attachment->content, true),
            ])->all();

        return ['images' => array_values($images), 'skipped' => $all->count() - count($chosen)];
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
        if (! $this->canSeeProject($user, $projectId)) {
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
                $this->storeAttachment($report, $user, 'screenshot', null, self::description($image['description'] ?? null), null, $image);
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
            $locked = $this->lock($report);
            $this->refuseWhenFull($locked);
            $comment = $this->addComment($locked, $user, 'comment', $body, true, $via);
            $this->notifyMentioned($locked, $user, $comment);
            // The reporter's answer ends the question, and so does the owner's answer or decision on a question a
            // builder asked. A remark of another member does not, and neither does the owner working as builder: asking
            // the question as a comment right after their own "vraag open" must not close it.
            if ($locked->status === ReportStatus::Question && $this->answersQuestion($locked, $user)) {
                $this->changeStatus($locked, $user, ReportStatus::Accepted, null);
            }
            $locked->touch();

            return $locked;
        });
    }

    /**
     * Changes the status as a builder or the owner. Members change a status only by answering (comment).
     *
     * @param  array{instructions: ?string, url: ?string}|null  $test  required to set "te testen" (ADR 0074); calling it
     *                                                                 again replaces the instructions and drops an approval
     */
    public function setStatus(User $user, Report $report, ReportStatus $to, ?string $version, ?string $reason, ?array $test = null): Report
    {
        if ($user->role === UserRole::Member) {
            throw new ReportException('status_not_allowed');
        }
        if ($to === ReportStatus::Building) {
            return $this->startBuilding($user, $report);
        }

        return DB::transaction(function () use ($user, $report, $to, $version, $reason, $test): Report {
            $locked = $this->lock($report);
            $from = $locked->status;
            if ($from === $to && $to !== ReportStatus::Testing) {
                throw new ReportException('status_unchanged', ['status' => $to->label()]);
            }
            if ($from->isFinal() || $to->isFinal()) {
                $this->refuseGithub($locked); // the issue decides open or closed; the open statuses are ours (ADR 0031)
            }
            if ($from->isFinal()) {
                // Only the owner reopens, and only to accepted.
                if (! $user->isOwner() || $to !== ReportStatus::Accepted) {
                    throw new ReportException('final', ['status' => $from->label()]);
                }
                $locked->version = null;
                $locked->rejection_reason = null;
            } elseif ($to === ReportStatus::Accepted) {
                // The owner may end an open question by hand (the reporter left). A report a builder session dropped
                // halfway ("in bouw") or whose PR was closed unmerged ("PR open") may go back to accepted by the owner
                // or a builder; a builder always says why (the reason becomes part of the status line). Otherwise it
                // stays stuck.
                $handBack = in_array($from, [ReportStatus::Building, ReportStatus::PrOpen, ReportStatus::Testing], true);
                if (! $handBack && ! ($user->isOwner() && $from === ReportStatus::Question)) {
                    throw new ReportException('never_accepted');
                }
                if ($handBack && ! $user->isOwner() && ($reason === null || trim($reason) === '')) {
                    throw new ReportException('hand_back_reason_required');
                }
                if ($from === ReportStatus::PrOpen) {
                    // The PR was closed unmerged: forget it, so "PR open" needs a new link-pr. The conversation keeps it.
                    $locked->pr_number = null;
                    $locked->pr_url = null;
                }
            }

            if (in_array($to, [ReportStatus::PrOpen, ReportStatus::Testing, ReportStatus::Done], true) && $from === ReportStatus::Question) {
                throw new ReportException('answer_question_first'); // same rule as linkPr: never close a question silently
            }
            if ($to === ReportStatus::Testing) {
                if (! in_array($from, [ReportStatus::Building, ReportStatus::PrOpen, ReportStatus::Testing], true)) {
                    throw new ReportException('testing_after_build', ['status' => $from->label()]);
                }
                $instructions = trim($test['instructions'] ?? '');
                if ($instructions === '') {
                    throw new ReportException('test_instructions_required');
                }
                $url = trim($test['url'] ?? '');
                $locked->test_instructions = $instructions;
                $locked->test_url = $url === '' ? null : $url;
                $locked->test_round++;
            }
            if ($to === ReportStatus::PrOpen && $locked->pr_number === null) {
                throw new ReportException('link_pr_first');
            }
            if ($to === ReportStatus::Done) {
                // A task without reporter (the owner's own, a GitHub issue) needs no version (ADR 0057).
                if (($version === null || $version === '') && $locked->reporter_id !== null) {
                    throw new ReportException('version_required');
                }
                $locked->version = $version === '' ? null : $version;
            }
            if ($to === ReportStatus::Rejected) {
                if ($reason === null || $reason === '') {
                    throw new ReportException('reason_required');
                }
                $locked->rejection_reason = $reason;
            }
            $this->changeStatus($locked, $user, $to, $to === ReportStatus::Done ? $version : $reason);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Links a pull request (number or github.com URL) and moves accepted, open question or building to PR open. The
     * PR itself shows the build went on, so an open question is closed by linking (the status line says so).
     */
    public function linkPr(User $user, Report $report, int $number, ?string $url): Report
    {
        if ($user->role === UserRole::Member) {
            throw new ReportException('status_not_allowed');
        }

        return DB::transaction(function () use ($user, $report, $number, $url): Report {
            $locked = $this->lock($report);
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            if ($locked->pr_number === $number && $locked->pr_url === $url && $locked->status === ReportStatus::PrOpen) {
                return $locked; // Same PR again: nothing changes, so a retry stays idempotent.
            }
            $locked->pr_number = $number;
            $locked->pr_url = $url;
            $this->addComment($locked, $user, 'status', 'PR #'.$number.' gekoppeld'.($url !== null ? ': '.$url : '').'.');
            if ($locked->status !== ReportStatus::PrOpen) {
                $this->changeStatus($locked, $user, ReportStatus::PrOpen, null);
            }
            $locked->save();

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
            $locked = $this->lock($report);
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            $count = ReportAttachment::query()->where('report_id', $locked->id)->where('kind', 'option')->count();
            if ($count >= ReportAttachment::MAX_OPTIONS) {
                throw new ReportException('too_many_options', ['max' => ReportAttachment::MAX_OPTIONS]);
            }
            $label = 'ABCDEFGH'[$count];
            $this->storeAttachment($locked, $user, 'option', $label, $title, $artifactUrl, $image);
            $this->addComment($locked, $user, 'status', self::OPTION_PREFIX.$label.' toegevoegd: '.$title.'.');
            if ($locked->status !== ReportStatus::Question) {
                $this->changeStatus($locked, $user, ReportStatus::Question, null);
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
            $locked = $this->lock($report);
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
            $description = self::description($description);
            $this->addComment($locked, $user, 'status', self::SCREENSHOT_PREFIX.($description !== null ? ': '.$description : '').'.');
            $this->storeAttachment($locked, $user, 'screenshot', null, $description, null, $image);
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
            $locked = $this->lock($report);
            if ($user->id !== $locked->reporter_id && ! $user->isOwner()) {
                throw new ReportException('reporter_only');
            }
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            if (array_intersect(['title', 'body'], array_keys($changes)) !== []) {
                $this->refuseGithub($locked);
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
            $this->addComment($locked, $user, 'status', self::UPDATE_PREFIX.': '.implode(', ', $changed).'.');
            $locked->save();

            return $locked;
        });
    }

    /** A trimmed description of at most the column width, or null when empty. */
    private static function description(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : mb_substr($description, 0, ReportAttachment::MAX_DESCRIPTION);
    }

    /**
     * The reporter (or the owner) picks a mockup option in the dashboard: one comment "Ik kies optie B: …" and the open
     * question goes back to accepted, in one transaction.
     */
    public function chooseOption(User $user, Report $report, string $attachmentId): Report
    {
        return DB::transaction(function () use ($user, $report, $attachmentId): Report {
            $locked = $this->lock($report);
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
            $this->refuseWhenFull($locked);
            $this->addComment($locked, $user, 'comment', 'Ik kies optie '.$option->label.': '.$option->title.'.');
            $this->changeStatus($locked, $user, ReportStatus::Accepted, null);
            $locked->save();

            return $locked;
        });
    }

    /**
     * The raw image of one attachment of a report, or null when it does not belong to that report.
     *
     * @return array{mime: string, data: string}|null
     */
    public function image(Report $report, string $attachmentId): ?array
    {
        $attachment = ReportAttachment::query()->select(['mime', 'content'])->where('report_id', $report->id)
            ->whereKey($attachmentId)->first();
        if ($attachment === null) {
            return null;
        }

        $data = base64_decode($attachment->content, true);

        return $data === false ? null : ['mime' => $attachment->mime, 'data' => $data];
    }

    /** Accepted → building in one conditional update, so only one builder session wins. */
    /**
     * Claims a report for building: from "akkoord", or from "vraag open" once the owner has decided the build may go on
     * (the reporter's or owner's answer normally puts it back to "akkoord", but a decision can be missed). The row lock
     * makes the claim atomic: a second session finds "in bouw" and gets "already_taken".
     */
    private function startBuilding(User $user, Report $report): Report
    {
        return DB::transaction(function () use ($user, $report): Report {
            $locked = $this->lock($report);
            $from = $locked->status;
            if (! in_array($from, [ReportStatus::Accepted, ReportStatus::Question, ReportStatus::Testing], true)) {
                throw new ReportException($from->isFinal() ? 'final' : 'already_taken', ['status' => $from->label()]);
            }
            $this->changeStatus($locked, $user, ReportStatus::Building, null);
            $locked->save();

            return $locked;
        });
    }

    /**
     * "Akkoord" (ADR 0074): the reporter, a tester or the owner tried the change out in the dashboard and it is good. Stores who and
     * when; the task stays "te testen" (approved, waiting for release) until a builder sets it to done.
     *
     * @param  int  $round  the test round the person looked at; a newer build refuses the verdict
     */
    public function approve(User $user, Report $report, int $round): Report
    {
        return DB::transaction(function () use ($user, $report, $round): Report {
            $locked = $this->lockForVerdict($user, $report, $round);
            if ($locked->approved_at !== null) {
                return $locked; // A double tap keeps the first approval.
            }
            $locked->approved_by = $user->id;
            $locked->approved_at = CarbonImmutable::now();
            $this->addComment($locked, $user, 'status', self::APPROVAL_PREFIX.' van de test.', false);
            $locked->save();

            return $locked;
        });
    }

    /**
     * "Niet goed" (ADR 0074): the reason becomes a comment and the task goes back to accepted with high priority, so a
     * builder picks it up again. Also possible after an approval, as long as it is not done.
     */
    public function refuseTest(User $user, Report $report, int $round, string $reason): Report
    {
        return DB::transaction(function () use ($user, $report, $round, $reason): Report {
            $locked = $this->lockForVerdict($user, $report, $round);
            $this->refuseWhenFull($locked);
            $this->addComment($locked, $user, 'comment', 'Niet goed: '.$reason);
            $this->changeStatus($locked, $user, ReportStatus::Accepted, null);
            $locked->priority = 'high';
            $locked->save();

            return $locked;
        });
    }

    /**
     * Who may approve or refuse this task: the owner, or a member who filed it or is tester of its project (ADR 0076);
     * never a builder. Says nothing about the connection: lockForVerdict() refuses every token.
     */
    public function mayJudge(User $user, Report $report): bool
    {
        if ($user->isOwner()) {
            return true;
        }

        return $user->role === UserRole::Member
            && ($report->reporter_id === $user->id || $this->members->isTester($user->id, $report->project_id));
    }

    /**
     * The gate of every verdict. A token means the AI connection (MCP): never an approval, not even with the owner's own
     * connector. Then only someone who may judge this task.
     */
    private function lockForVerdict(User $user, Report $report, int $round): Report
    {
        if (self::via($user) !== 'dashboard') {
            throw new ReportException('verdict_dashboard_only');
        }
        $locked = $this->lock($report);
        if (! $this->mayJudge($user, $locked)) {
            throw new ReportException('verdict_not_allowed');
        }
        if ($locked->status !== ReportStatus::Testing) {
            throw new ReportException('not_testing', ['status' => $locked->status->label()]);
        }
        if ($locked->test_round !== $round) {
            throw new ReportException('test_changed');
        }

        return $locked;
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

    private function changeStatus(Report $report, User $user, ReportStatus $to, ?string $note): void
    {
        $text = self::statusLine($report->status, $to, $note);
        $report->status = $to;
        // An approval belongs to the build that was tested (ADR 0074): only finishing keeps it.
        if ($to !== ReportStatus::Done) {
            $report->approved_by = null;
            $report->approved_at = null;
        }
        $this->tasks->applyBoard($report);
        // Closing (done/rejected) always works, also at the line cap: otherwise a full report stays open forever.
        $this->addComment($report, $user, 'status', $text, ! $to->isFinal());
        if ($to === ReportStatus::Testing) {
            // Who has to test (ADR 0074): the reporter, or the owner for a task nobody filed, plus the testers of the
            // project (ADR 0076). Also when that is the account that set the status (the owner's own connector does the
            // building then).
            $reportId = $report->id;
            $round = $report->test_round;
            $recipient = $report->reporter_id ?? User::query()->where('role', UserRole::Owner->value)->value('id');
            $recipients = $this->members->testerIdsOf($report->project_id);
            if (is_string($recipient)) {
                $recipients[] = $recipient;
            }
            foreach (array_unique($recipients) as $recipientId) {
                DB::afterCommit(fn () => NotifyReporterOfTesting::dispatch($reportId, $round, $recipientId));
            }
        }
        if ($to === ReportStatus::Question) {
            // Reporter and owner (ADR 0044), never the one who asks. Dispatched only after the commit, because the unique
            // lock is taken on dispatch and must not outlive a rollback; a minute late, because the question text is
            // often written right after the status (ADR 0035).
            $reportId = $report->id;
            $ownerId = User::query()->where('role', UserRole::Owner->value)->value('id');
            $recipients = [];
            foreach ([$report->reporter_id, $ownerId] as $candidate) {
                if (is_string($candidate)) {
                    $recipients[$candidate] = $candidate;
                }
            }
            foreach ($recipients as $recipientId) {
                if ($recipientId !== $user->id) {
                    DB::afterCommit(fn () => NotifyReporterOfQuestion::dispatch($reportId, $recipientId)->delay(now()->addMinute()));
                }
            }
        }
    }

    /** Every caller holds the row lock, so the count cannot race. */
    private function addComment(Report $report, User $user, string $kind, string $body, bool $capped = true, ?string $via = null): ReportComment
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

    /**
     * Where the user acts from: an access token (the OAuth connector, ADR 0019, or a builder token) means the AI
     * connection (MCP); the dashboard signs in with a session and has none (ADR 0033).
     */
    private static function via(User $user): string
    {
        return $user->currentAccessToken() !== null ? 'mcp' : 'dashboard';
    }

    /**
     * @param  array{mime: string, width: int, height: int, size: int, content: string}  $image
     */
    private function storeAttachment(Report $report, User $user, string $kind, ?string $label, ?string $title, ?string $artifactUrl, array $image): void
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

    private function lock(Report $report): Report
    {
        return Report::query()->select(Report::COLUMNS)->whereKey($report->id)->lockForUpdate()->firstOrFail();
    }

    /** A GitHub task follows its issue (ADR 0017): title, text and open or closed are changed there. */
    private function refuseGithub(Report $report): void
    {
        if ($report->github_issue_number !== null) {
            throw new ReportException('github_managed', ['number' => $report->github_issue_number]);
        }
    }

    private function refuseBuilder(User $user): void
    {
        if ($user->role === UserRole::Builder) {
            throw new ReportException('builder_cannot_report');
        }
    }

    /**
     * @param  array<mixed>  $projectIds
     * @return array<string, string>
     */
    private function projectCodes(array $projectIds): array
    {
        return $this->projects->labels($projectIds);
    }

    /**
     * @param  array<string, string>  $codes
     * @return array<string, mixed>
     */
    private function summary(Report $report, array $codes): array
    {
        return [
            'id' => $report->id,
            'project_id' => $report->project_id,
            'code' => $report->code,
            'project' => $codes[$report->project_id] ?? null,
            'type' => match ($report->type) {
                null => null,
                'bug' => 'bug',
                default => 'wens',
            },
            'priority' => match ($report->priority) {
                null => null,
                'low' => 'laag',
                'high' => 'hoog',
                default => 'normaal',
            },
            'status' => $report->status->label(),
            'reported' => $report->reporter_id !== null,
            'title' => $report->title,
            'page' => $report->page,
            'device' => match ($report->device) {
                'phone' => 'telefoon',
                'pc' => 'pc',
                default => null,
            },
            'pr' => $report->pr_number === null ? null : ['number' => $report->pr_number, 'url' => $report->pr_url],
            'version' => $report->version,
            'rejection_reason' => $report->rejection_reason,
            'created_at' => $report->created_at->toIso8601String(),
            'updated_at' => $report->updated_at->toIso8601String(),
        ];
    }

    /** Refuses a new comment once the report holds the maximum; call it with the report locked. */
    private function refuseWhenFull(Report $report): void
    {
        if (ReportComment::query()->where('report_id', $report->id)->where('kind', 'comment')->count() >= ReportComment::MAX_PER_REPORT) {
            throw new ReportException('too_many_comments', ['max' => ReportComment::MAX_PER_REPORT]);
        }
    }
}

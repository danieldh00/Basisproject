<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Idea\IdeaOverview;
use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Project\ProjectActivity;
use App\Domains\Project\ProjectOverview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Activity over the last N days in one call (P5 part 2, ADR 0023): built for live artifacts (a weekly overview
 * that reads the dashboard on every open) and for Claude summarising the week. Read-only, structured content,
 * so a page gets the object as payload without parsing text.
 */
#[IsReadOnly]
#[Name('activity-overview')]
#[Description('Activiteit over de laatste N dagen (standaard 7): per project afgeronde en nieuwe taken, laatste activiteit en of een actief project stilstaat (14 dagen niets), plus nieuwe ideeën (lijst tot 50, aantal exact) en totalen. Tijden in UTC. Taken uit GitHub-issues tellen als nieuw vanaf hun eerste synchronisatie.')]
final class ActivityOverviewTool extends Tool
{
    public const int DEFAULT_DAYS = 7;

    public const int MAX_DAYS = 90;

    /** New ideas in the overview; enough for a quarter of capturing ideas. */
    public const int IDEAS_LIMIT = 50;

    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectActivity $activity, ProjectOverview $projects, IdeaOverview $ideas): ResponseFactory
    {
        $input = $request->validate(['days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_DAYS]]);
        $days = McpInput::int($input, 'days') ?? self::DEFAULT_DAYS;

        $now = CarbonImmutable::now('UTC');
        $from = $now->subDays($days);
        $projectRows = $activity->since($from, $now);
        $newIdeas = $ideas->createdSince($from, self::IDEAS_LIMIT);

        $openTasks = 0;
        $done = 0;
        $added = 0;
        $stalled = 0;
        foreach ($projectRows as $row) {
            $openTasks += $row['tasks_total'] - $row['tasks_done'];
            $done += $row['done_in_period'];
            $added += $row['added_in_period'];
            $stalled += $row['stalled'] ? 1 : 0;
        }

        return Response::structured([
            'period' => [
                'days' => $days,
                'from' => $from->toIso8601ZuluString(),
                'to' => $now->toIso8601ZuluString(),
                'stall_days' => ProjectActivity::STALL_DAYS,
            ],
            'totals' => [
                'projects_by_status' => $projects->countsByStatus(),
                'open_tasks' => $openTasks,
                'tasks_done' => $done,
                'tasks_added' => $added,
                'new_ideas' => $ideas->countCreatedSince($from),
                'stalled_projects' => $stalled,
            ],
            'projects' => $projectRows,
            'new_ideas' => $newIdeas,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(1)->max(self::MAX_DAYS)
                ->description('Aantal dagen terug, 1 tot '.self::MAX_DAYS.' (standaard '.self::DEFAULT_DAYS.')'),
        ];
    }
}

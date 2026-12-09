<?php

namespace App\Domains\Mcp;

use App\Domains\Mcp\Tools\ActivityOverviewTool;
use App\Domains\Mcp\Tools\AddTaskTool;
use App\Domains\Mcp\Tools\CreateIdeaTool;
use App\Domains\Mcp\Tools\CreateProjectTool;
use App\Domains\Mcp\Tools\GetProjectTool;
use App\Domains\Mcp\Tools\ListIdeasTool;
use App\Domains\Mcp\Tools\ListProjectsTool;
use App\Domains\Mcp\Tools\Reports\AddAttachmentTool;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\CreateRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\LinkPrTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\Reports\SetRequestStatusTool;
use App\Domains\Mcp\Tools\SearchTool;
use App\Domains\Mcp\Tools\SetTaskDoneTool;
use App\Domains\Mcp\Tools\SetTaskStatusTool;
use App\Domains\Mcp\Tools\Tasks\CommentTaskTool;
use App\Domains\Mcp\Tools\Tasks\GetTaskTool;
use App\Domains\Mcp\Tools\Tasks\LinkTaskPrTool;
use App\Domains\Mcp\Tools\Tasks\ListTasksTool;
use App\Domains\Mcp\Tools\UpdateProjectTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The remote MCP server behind POST /mcp (P5, ADR 0019). Claude reads projects, tasks and ideas and writes
 * back a small, explicit set of changes (the owner can also create a project). Nothing is deleted or archived through here, and GitHub issue
 * tasks stay read-only. Every write is in the audit log.
 * Which tools a user gets depends on the role (McpRoles): the owner all, a member the report tools of a reporter, a
 * builder those of a builder (ADR 0028) plus the task tools on its own projects (ADR 0037).
 */
#[Name('Dashboard')]
#[Version('1.6.0')]
#[Instructions(<<<'MD'
    Persoonlijk dashboard van de eigenaar met projecten (code PRJ-0001), taken per project en ideeën (IDE-0001).
    Gebruik list-projects of get-project om de actuele stand te lezen vóór je iets wijzigt; zoek met search (ook op tags).
    Voor een week- of periodeoverzicht (ook in een live artifact): activity-overview, één aanroep met alles.
    Schrijven kan alleen met create-project, add-task, set-task-done, set-task-status, update-project en create-idea; verwijderen en archiveren gaan via het dashboard zelf.
    Taken met een GitHub-issuenummer volgen GitHub en zijn hier alleen-lezen. Elke melding staat als taak (TAK-0001 · titel) op het bord van zijn project; die taak volgt de melding.
    Meldingen (bugs en wensen, code TAK-0001): list-open-requests, get-request en comment-request voor iedereen;
    create-request voor melders; set-request-status, link-pr en add-attachment voor bouwers. Je ziet alleen je eigen projecten
    en alleen de tools die bij je rol horen. Een nieuwe melding start op "akkoord"; "in bouw" kan alleen vanuit "akkoord".
    Gewone taken op het bord (geen melding): list-tasks, get-task, set-task-status, comment-task en link-task-pr voor bouwers.
    Een taak die de eigenaar op het bord zet is goedgekeurd werk. Vraag bij twijfel via comment-task en zet de taak op waiting.
    MD)]
final class DashboardServer extends Server
{
    /** @var array<int, class-string<Server\Tool>> */
    protected array $tools = [
        ListProjectsTool::class,
        GetProjectTool::class,
        ListIdeasTool::class,
        ActivityOverviewTool::class,
        SearchTool::class,
        AddTaskTool::class,
        SetTaskDoneTool::class,
        SetTaskStatusTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
        CommentTaskTool::class,
        LinkTaskPrTool::class,
        UpdateProjectTool::class,
        CreateIdeaTool::class,
        CreateProjectTool::class,
        ListOpenRequestsTool::class,
        GetRequestTool::class,
        CreateRequestTool::class,
        CommentRequestTool::class,
        SetRequestStatusTool::class,
        LinkPrTool::class,
        AddAttachmentTool::class,
    ];

    /** @var array<int, class-string<Server\Resource>> */
    protected array $resources = [];

    /** @var array<int, class-string<Server\Prompt>> */
    protected array $prompts = [];
}

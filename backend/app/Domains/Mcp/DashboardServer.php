<?php

namespace App\Domains\Mcp;

use App\Domains\Mcp\Tools\ActivityOverviewTool;
use App\Domains\Mcp\Tools\AddTaskTool;
use App\Domains\Mcp\Tools\CreateIdeaTool;
use App\Domains\Mcp\Tools\CreateProjectTool;
use App\Domains\Mcp\Tools\GetProjectTool;
use App\Domains\Mcp\Tools\ListIdeasTool;
use App\Domains\Mcp\Tools\ListProjectsTool;
use App\Domains\Mcp\Tools\SetTaskDoneTool;
use App\Domains\Mcp\Tools\UpdateProjectTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The remote MCP server behind POST /mcp (P5, ADR 0019). Claude reads projects, tasks and ideas and writes
 * back a small, explicit set of changes (the owner can also create a project). Nothing is deleted or archived through here, and GitHub issue
 * tasks stay read-only. Every write is in the audit log.
 */
#[Name('Dashboard')]
#[Version('1.2.0')]
#[Instructions(<<<'MD'
    Persoonlijk dashboard van de eigenaar met projecten (code PRJ-0001), taken per project en ideeën (IDE-0001).
    Gebruik list-projects of get-project om de actuele stand te lezen vóór je iets wijzigt.
    Voor een week- of periodeoverzicht (ook in een live artifact): activity-overview, één aanroep met alles.
    Schrijven kan alleen met create-project, add-task, set-task-done, update-project en create-idea; verwijderen en archiveren gaan via het dashboard zelf.
    Taken met een GitHub-issuenummer volgen GitHub en zijn hier alleen-lezen.
    MD)]
final class DashboardServer extends Server
{
    /** @var array<int, class-string<Server\Tool>> */
    protected array $tools = [
        ListProjectsTool::class,
        GetProjectTool::class,
        ListIdeasTool::class,
        ActivityOverviewTool::class,
        AddTaskTool::class,
        SetTaskDoneTool::class,
        UpdateProjectTool::class,
        CreateIdeaTool::class,
        CreateProjectTool::class,
    ];

    /** @var array<int, class-string<Server\Resource>> */
    protected array $resources = [];

    /** @var array<int, class-string<Server\Prompt>> */
    protected array $prompts = [];
}

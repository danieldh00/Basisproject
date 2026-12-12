<?php

namespace App\Domains\Mcp;

use App\Domains\Mcp\Skills\BuildReportSkill;
use App\Domains\Mcp\Skills\MakeReportSkill;
use App\Domains\Mcp\Skills\WriteReplySkill;
use App\Domains\Mcp\Tools\ActivityOverviewTool;
use App\Domains\Mcp\Tools\AddTaskTool;
use App\Domains\Mcp\Tools\CreateIdeaTool;
use App\Domains\Mcp\Tools\CreateProjectTool;
use App\Domains\Mcp\Tools\GetProjectTool;
use App\Domains\Mcp\Tools\GetSkillTool;
use App\Domains\Mcp\Tools\ListIdeasTool;
use App\Domains\Mcp\Tools\ListProjectsTool;
use App\Domains\Mcp\Tools\Reports\AddAttachmentTool;
use App\Domains\Mcp\Tools\Reports\AddRequestAttachmentTool;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\CreateRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\LinkPrTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\Reports\SetRequestStatusTool;
use App\Domains\Mcp\Tools\Reports\UpdateRequestTool;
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
#[Version('1.10.0')]
#[Instructions(<<<'MD'
    Werkregels staan als skills (melding-maken, melding-bouwen, reactie-schrijven). Laadt je client geen skills, roep dan get-skill aan (zonder argument: alle skills van jouw rol) vóór je een melding maakt of oppakt of een reactie schrijft.
    Persoonlijk dashboard van de eigenaar met projecten (code PRJ-0001), taken per project en ideeën (IDE-0001).
    Gebruik list-projects of get-project om de actuele stand te lezen vóór je iets wijzigt; zoek met search (ook op tags).
    Voor een week- of periodeoverzicht (ook in een live artifact): activity-overview, één aanroep met alles.
    Schrijven kan alleen met create-project, add-task, set-task-done, set-task-status, update-project en create-idea; verwijderen en archiveren gaan via het dashboard zelf.
    Taken met een GitHub-issuenummer volgen GitHub en zijn hier alleen-lezen. Elke melding staat als taak (TAK-0001 · titel) op het bord van zijn project; die taak volgt de melding.
    Meldingen (bugs en wensen, code TAK-0001): list-open-requests, get-request en comment-request voor iedereen;
    create-request, update-request en add-request-attachment voor melders; set-request-status, link-pr en add-attachment voor bouwers. Je ziet alleen je eigen projecten
    en alleen de tools die bij je rol horen. Een nieuwe melding start op "akkoord"; "in bouw" kan alleen vanuit "akkoord".
    Gewone taken op het bord (geen melding): list-tasks, get-task, set-task-status, comment-task en link-task-pr voor bouwers.
    Een taak die de eigenaar op het bord zet is goedgekeurd werk. Vraag bij twijfel via comment-task en zet de taak op waiting.

    Een melding maken (melders): de bouwer moet hem in één keer kunnen bouwen, zonder terug te vragen. Vraag daarom alles
    uit VÓÓR create-request; achteraf eisen in reacties zijn te laat. Wat de melder niet weet: "weet ik niet" of
    "maakt niet uit", dan kiest de bouwer. Gebruik gewone, niet-technische taal tegen de melder.
    Altijd: bug of wens; titel (wat er moet gebeuren, één zin); waar (menupad zoals in de app en de URL); apparaat
    (pc, telefoon of beide); rol van de gebruiker; huidige situatie stap voor stap; gewenste situatie stap voor stap;
    klaar als (1 tot 3 controleerbare zinnen); wat er niet bij hoort; prioriteit en waarom; samenhangende TAK-nummers.
    Bij een bug ook: genummerde stappen om het na te doen; wat er gebeurde en wat je verwachtte, foutmelding letterlijk;
    wanneer (datum en tijd) en of het altijd of soms gebeurt; bij welk artikel, klant of order.
    Bij een wens ook: wie het gebruikt en hoe vaak; moet hebben en mag ook, op volgorde; wat als het niet precies zo kan
    (liever A, liever B of eerst vragen); voorbeelden van tekst, getallen of indeling; verandert het uiterlijk, dan of de
    melder eerst schermopties wil zien of de bouwer vrij laat.
    Schermafbeeldingen: vraag altijd minstens één van de huidige situatie, bij een bug ook van de foutmelding, en zet ze
    direct bij create-request met per afbeelding één zin wat erop staat. Ze blijven privé in het dashboard.
    Controle vóór het insturen: lees de melding terug aan de melder en vraag "Kan iemand die er niet bij was dit bouwen
    zonder vragen?". Pas dan create-request.
    Aanvullen: komt er iets bij, pas dan de melding zelf aan met update-request (en add-request-attachment voor een
    afbeelding), niet alleen met een reactie. Een nieuwe wens is een nieuwe melding.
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
        GetSkillTool::class,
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
        UpdateRequestTool::class,
        AddRequestAttachmentTool::class,
        CommentRequestTool::class,
        SetRequestStatusTool::class,
        LinkPrTool::class,
        AddAttachmentTool::class,
    ];

    /** @var array<int, class-string<Server\Resource>> */
    protected array $resources = [];

    /** @var array<int, class-string<Server\Skill>> */
    protected array $skills = [
        MakeReportSkill::class,
        BuildReportSkill::class,
        WriteReplySkill::class,
    ];

    /** @var array<int, class-string<Server\Prompt>> */
    protected array $prompts = [];
}

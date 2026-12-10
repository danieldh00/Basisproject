# ADR 0037: Gewone taken voor bouwers via MCP

- Status: geaccepteerd (Daniël 2026-12-09: "ja doe dat", op de vraag of de routine ook gewone taken van het bord moet oppakken)
- Datum: 2026-12-09
- Bouwt op: ADR 0019 (MCP), ADR 0028 (meldingen via MCP, rollen), ADR 0031 (takenbord), ADR 0033 (melding als kaartje),
  ADR 0034 (bouwtokens)

## Context

De geplande routine van een bouwer (eigen Claude van een project, met bouwtoken) haalt alleen meldingen op
(`list-open-requests`). Taken die de eigenaar zelf op het bord zet, ziet hij niet: `get-project`, `set-task-done` en
`set-task-status` zijn alleen voor de eigenaar. Er was ook geen plek om bij een gewone taak een vraag te stellen of een
PR te koppelen.

## Besluit

- **Vijf tools voor eigenaar en bouwer** (`McpRoles::builder()`), altijd binnen de projecten van de gebruiker (bouwer:
  `project_members`; eigenaar: alles). Een project of taak buiten die projecten is "niet gevonden", en voor een bouwer
  ook een gearchiveerd project (afgerond werk), ook als hij het op code of id noemt.
  - `list-tasks`: open taken (of één status) van één project of van alle eigen projecten, in bordvolgorde, max. 100,
    toelichting ingekort tot 300 tekens.
  - `get-task`: één taak met volledige toelichting, sectie, PR en de nieuwste 100 reacties (`comments_truncated` als er oudere zijn).
  - `set-task-status`: bestond al voor de eigenaar; nu ook voor de bouwer, met dezelfde regels (GitHub-taak alleen tussen
    open kolommen, kaartje van een melding volgt de melding).
  - `comment-task`: reactie bij een taak (vraag, voortgang). Max. 300 per taak.
  - `link-task-pr`: PR-nummer of GitHub-link; een open taak gaat naar "bezig", ook vanuit "wacht": een PR betekent dat er weer gebouwd wordt. Wacht de bouwer daarna nog op een antwoord, dan zet hij de taak zelf terug op "wacht".
- **Kaartjes van meldingen vallen erbuiten**: `list-tasks` laat ze weg, `get-task`, reageren en PR koppelen worden geweigerd met een
  verwijzing naar de melding-tools. Zo heeft een melding één gesprek en één status.
- **Een taak op het bord is goedgekeurd werk**: de eigenaar zet hem er zelf op; er is geen akkoordstap zoals bij meldingen.
  Twijfelt de bouwer, dan stelt hij een vraag (`comment-task`) en zet de taak op "wacht".
- **Datamodel (migratie 0023)**: tabel `project_task_comments` (taak, auteur, tekst max. 5000, `via` mcp|dashboard) en op
  `project_tasks` de kolommen `pr_number`, `pr_url` en `comment_count`. De teller wordt in dezelfde transactie als de
  reactie opgehoogd (onder rijslot), zodat het bord geen telling per taak hoeft te doen.
- **SPA**: het kaartje toont "n reacties" en "PR #n" (link naar de PR of naar de repository van het project). Een geopende
  taak toont het gesprek met een antwoordvak (`GET|POST /api/projects/{id}/tasks/{id}/comments`, alleen eigenaar).
  Sluit aan op de bestaande kaartstijl; geen nieuw scherm.

## Gevolgen

- Geen nieuwe rechten of rollen; een bouwer ziet nog steeds geen schermen.
- Elke schrijfactie staat in het logboek (`mcp.task_commented`, `mcp.task_pr_linked`, `mcp.task_status_set`).
- Een bouwer krijgt geen mail of teller bij een antwoord: de routine leest `get-task` opnieuw bij taken op "wacht".
- MCP-server versie 1.6.0.

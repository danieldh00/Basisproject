# ADR 0033: Meldingen als kaartje op het takenbord, open vraag duidelijk

- Status: geaccepteerd (Daniël 2026-12-09: "elke melding een los kaartje, de melding in de taak"; keuze "Inbox die naar het kaartje leidt")
- Datum: 2026-12-09
- Bouwt op: ADR 0028 (meldingen via MCP), ADR 0029 (scherm meldingen), ADR 0031 (takenbord per project)

## Context

Meldingen (TAK-xxxx) stonden in een eigen scherm, los van de taken van het project. Een open vraag van de bouwer aan de
melder viel weg in het gesprek: niet te zien aan wie de vraag gesteld was, wie aan zet was, en dat de vraag via Claude
(MCP) kwam en niet door Daniël zelf getypt was.

## Besluit

- **Elke melding is een taak op het bord van zijn project**: kolom `project_tasks.report_id` (uniek, verwijst naar de
  melding, verdwijnt mee). Een nieuwe melding maakt het kaartje direct aan; bestaande meldingen krijgen er een via de
  migratie (titel `TAK-0001 · titel`, achteraan het bord).
- **De taakstatus volgt de melding**: akkoord → Te doen, vraag open → Wacht, in bouw en PR open → Bezig, klaar en
  afgewezen → afgerond. Status, titel en verwijderen zijn op zo'n kaartje vergrendeld (zoals bij GitHub-taken); verplaatsen
  naar een andere sectie mag wel. Wijzigen gaat via de melding zelf.
- **Het kaartje openen = de melding**: `/projecten/:id/taken/melding/:reportId` toont het bestaande gesprek in het paneel
  naast het bord. Het scherm Meldingen blijft als inbox ("Wacht op jou" / "Wacht op melder") en linkt naar dat kaartje.
- **Open vraag**: een blok "Open vraag aan <melder>" boven het gesprek, met wie de vraag stelde, of dat via Claude ging,
  de vraag zelf en (voor de melder) direct een antwoordveld. De vraag is de laatste reactie van iemand anders dan de melder
  sinds de statusregel "→ vraag open" (of de vorige statuswijziging); alleen opties zonder tekst geeft "Kies een van de
  opties". Er komt geen apart vraagveld in de database: het gesprek blijft de bron.
- **Wie is aan zet**: `waiting_on` in lijst, detail en takenbord: `you` voor de melder, `reporter` voor de rest, alleen
  bij "vraag open".
- **Via Claude**: kolom `report_comments.via` (`dashboard` | `mcp`), gezet op basis van een tokenverzoek (connector of
  bouwtoken). Bestaande reacties krijgen `mcp` als er binnen 10 seconden een `mcp.report_*`-auditregel van dezelfde
  gebruiker voor dezelfde melding is.
- **MCP-tool `set-task-status`** (alleen eigenaar): zet een open taak op todo, doing of waiting. Niet voor afgeronde
  taken (daarvoor `set-task-done`), GitHub-taken of meldingkaartjes.
- **Melding bij een open vraag**: uitgewerkt in ADR 0035.

## Gevolgen

- Een vol bord (`Task::MAX_PER_PROJECT` taken) weigert de melding niet: een melder kan zelf geen taken opruimen. De melding
  komt er wel, alleen zonder kaartje (bereikbaar via de inbox). De backfill in migratie 0022 volgt dezelfde regel.
- Modulegrens: het Report-domein raakt het `Task`-model niet aan; de taakkant staat in `ProjectWork`
  (`addReportCard`, `setReportCardStatus`, `reportCardId`).
- De heuristiek voor de vraagtekst hangt af van de statusregel-tekst. Statusregel en zoekpatroon komen uit één plek
  (`ReportThread::statusLine` en `ReportThread::statusLinePattern`, net als `ReportThread::OPTION_PREFIX`); `ReportCardsTest` bewaakt dat
  ze bij elkaar passen.
- Project en Report kennen elkaar in twee richtingen: Report roept `ProjectWork` aan voor het kaartje, en
  `ListTasksController` (Project) vraagt `ReportTasks` om de meldinggegevens per kaartje. Dat is bewust: het zijn twee
  smalle services zonder gedeelde modellen, en een interface ertussen voegt nu alleen een laag toe. Komt er een derde
  soort gekoppeld kaartje, dan maken we er een interface van in Project (bijvoorbeeld `LinkedCardDetails`).

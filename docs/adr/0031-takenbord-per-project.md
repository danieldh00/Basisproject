# ADR 0031: Takenbord per project

- Status: geaccepteerd (mockup optie C gekozen door Daniël 2026-12-07; "elke taak een eigen kaartje" 2026-12-09)
- Datum: 2026-12-09
- Bouwt op: ADR 0016 (taken), ADR 0017 (GitHub-issuesync), ADR 0026 (lid en bouwer)

## Context

De taken van een project stonden als lange platte lijst in het smalle zijpaneel. Bij veel taken werd dat onoverzichtelijk,
en een project kon op "actief" staan terwijl nergens te zien was welke taken nu echt liepen. Daniël gebruikte voorvoegsels
als "woning:" om taken te groeperen.

## Besluit

- **Eigen bord per project** op `/projecten/:id/taken`, op de volle breedte naast het projectpaneel. Het zijpaneel toont
  alleen nog een samenvatting met de knop "Taken openen".
- **Elke taak is een eigen kaartje**: een klein kopje, de titel, een optionele toelichting (`description`, hoogstens 5000
  tekens) en het issuenummer. Klikken op de titel opent bewerken op het kaartje zelf.
- **Status per taak, los van de projectstatus**: Te doen, Bezig, Wacht, Klaar. Opslag: kolom `stage`
  (`todo`, `doing`, `waiting`) voor een open taak; afgerond blijft `done_at`. De API geeft één veld `status`
  (`done` zodra `done_at` gevuld is). Zo werken de GitHub-sync, het vinkje en de MCP-tool `set-task-done` ongewijzigd.
  Afvinken of heropenen zet `stage` terug op `todo`, zodat een heropende taak bij "Te doen" begint.
- **Twee weergaven van dezelfde kaartjes**: per status (standaard; de sectie is het kopje op het kaartje) en per sectie
  (kolom per sectie met voortgang; "Bezig" of "Wacht" is het kopje). De keuze staat in `localStorage`. Slepen naar een
  andere kolom wijzigt de status of de sectie; op een telefoon (geen slepen) doet het bewerkformulier hetzelfde.
- **Secties**: tabel `project_task_sections` (naam uniek per project zonder hoofdletters, eigen volgorde), `section_id`
  op de taak (een sectie weghalen houdt de taken). Eenmalige omzetting van voorvoegsels ("woning: x" wordt taak "x" in
  sectie "Woning") via `POST /tasks/sections-from-prefixes`; het bord biedt die alleen aan als er iets om te zetten is.
- **GitHub-taken**: titel en open/gesloten blijven van GitHub. Een eigen toelichting krijgen ze niet: de sync neemt de
  issuetekst bewust niet over (lang en vrij te typen) en de details staan in de issue achter de link op het kaartje.
  Verplaatsen tussen Te doen, Bezig en Wacht en een sectie kiezen mag wel. Sluiten of heropenen op GitHub zet de bordstatus terug op Te doen
  (een issue van een buitenstaander op Wacht, zie de aanvulling in ADR 0017).
- **Leden** (ADR 0026): zien het bord en voegen taken toe (ook met status en toelichting), maar vinken niet af, bewerken
  niet en slepen niet. De nieuwe routes staan niet op de ledenlijst van `RestrictMembers`, dus zijn alleen voor de eigenaar.
- **Projectkaart** toont naast "3/5 taken" ook "2 bezig" (`tasks_doing` in de projectresource).
- **MCP**: `add-task` kan een sectie (op naam, wordt aangemaakt), toelichting en status meegeven; `get-project` geeft
  de secties en per taak de status.
- Migratie 0020 is alleen toevoegend (expand): oude code negeert de nieuwe kolommen.

## Gevolgen en risico

- De volgorde binnen een statuskolom volgt de lijstvolgorde; slepen binnen dezelfde statuskolom verandert niets.
  Herschikken kan in de sectieweergave.
- Mobiel: de kolommen scrollen zijwaarts zoals het projectbord. Een eigen mobiele weergave is een volgende stap.
- Geen MCP-tool om de status van een bestaande taak te wijzigen; kan later naast `set-task-done`. (Ingehaald door ADR 0033: `set-task-status`.)

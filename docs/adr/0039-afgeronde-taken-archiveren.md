# ADR 0039: Afgeronde taken archiveren

- Status: geaccepteerd (Daniël 2026-12-09: afgeronde taken "vervuilen het bord heel erg", zeven dagen "nog steeds veel
  te lang"; de oplossing liet hij aan ons)
- Datum: 2026-12-09
- Bouwt voort op: ADR 0016 (taken), 0031 (takenbord), 0033 (meldingen als kaartje)

## Context

Afgeronde taken bleven op het takenbord staan. De kolom Klaar toonde er acht en vouwde de rest in, maar in de weergave
per sectie en in de telling bleven ze zichtbaar, en ze telden mee voor het maximum van 500 taken per project.

## Besluit

- Kolom `project_tasks.archived_at` (migratie 0024, `timestamptz`, index `(project_id, archived_at)`). Alleen een
  afgeronde taak kan gearchiveerd zijn (CHECK `archived_at IS NULL OR done_at IS NOT NULL`).
- **Automatisch**: de geplande opdracht `tasks:archive-done` (elk uur) archiveert taken die langer dan 24 uur afgerond
  én 24 uur niet gewijzigd zijn (`Task::ARCHIVE_AFTER_HOURS`). Eén UPDATE voor alle projecten.
- **Met de hand** (alleen eigenaar): `POST /api/projects/{project}/tasks/{task}/archive` (open taak = 422),
  `POST …/tasks/archive-done` (alle afgeronde van het project), `GET …/tasks/archive` (nieuwste 200, laatst afgerond
  eerst) en `DELETE …/tasks/{task}/archive` (terugzetten, blijft afgerond).
- Terugzetten raakt `updated_at`, dus de uurtaak laat de taak nog een dag staan. Heropenen (status, vinkje,
  heropend GitHub-issue, heropende melding) wist `archived_at`.
- Het bord (`GET …/tasks`), `get-project` en `list-tasks` (MCP) tonen alleen taken op het bord. De voortgang van het
  project, het weekoverzicht en zoeken tellen gearchiveerde taken nog mee: ze zijn wel gedaan.
- Het maximum van 500 per project telt alleen taken op het bord; het archief groeit zonder grens (alleen de nieuwste
  200 zijn in de SPA te zien).
- SPA: Klaar toont de laatste vijf, de rest ingeklapt; knop "Archiveren" op een afgerond kaartje, "Afgeronde
  archiveren" en "Archief" (lijst met "Terugzetten") boven het bord. Leden zien de knoppen niet.

## Gevolgen

- Een kaartje van een melding gaat ook naar het archief zodra de melding klaar is; de melding zelf blijft in de inbox.
- Oudere gearchiveerde taken dan de nieuwste 200 zijn alleen via de database te zien. Bij behoefte: paginering.
- De vorige release negeert de kolom (expand only) en toont gearchiveerde taken gewoon weer.

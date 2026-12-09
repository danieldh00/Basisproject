# ADR 0016: Taken per project (P1b)

- Status: geaccepteerd (wens Daniël 2026-12-06; uitwerking gekozen door Claude bij afwezigheid Daniël, herzienbaar)
- Datum: 2026-12-06

## Context

Daniël vroeg waarop de voortgang van een project is gebaseerd: tot nu toe een schuifje dat hij zelf zet.
Een project bestaat in de praktijk uit taken, en die taken komen straks ook uit GitHub-issues (P1d).

## Besluit

- Taken horen bij het domein `Project` (`app/Domains/Project/Task*.php`, eigen `task-routes.php`), tabel `project_tasks`: uuid, `project_id` (FK, cascade), `title` (max 500),
  `done_at` (timestamptz, null = open), `position` (volgorde), `github_issue_number` (null voor taken uit de app;
  uniek per project, voor P1d) en `timestampsTz`.
- API onder `/api/projects/{project}/tasks`: lijst, toevoegen (achteraan), gedeeltelijk bijwerken (`title`, `done`,
  `position`) en verwijderen. Een taak is alleen bereikbaar via zijn eigen project (anders 404). Maximaal 500 taken per project.
- **Afwijking: taken worden echt verwijderd** (projecten worden gearchiveerd). Een taak is klein en goedkoop; een
  archief van taken voegt niets toe. Bij GitHub-taken volgt de status het issue, niet een verwijdering.
- Voortgang: heeft een project taken, dan is `progress` = afgerond/totaal (afgerond op hele procenten) en
  `progress_from_tasks` = true; anders blijft de handmatige waarde gelden. De handmatige waarde blijft bewaard, zodat
  hij terugkomt als alle taken weg zijn. De projectresource levert `tasks_done` en `tasks_total` via `withCount`
  (twee subselects in dezelfde query, geen N+1).
- SPA: takenlijst in het zijpaneel onder het formulier (ontwerp "Taken A" van het canvas), open taken boven,
  afgeronde doorgestreept eronder; Enter voegt toe. Het schuifje verdwijnt zodra er taken zijn. De kaart toont
  "3/5 taken" in plaats van een percentage.

## Gevolgen

- Een taakwijziging verschuift het project niet in de lijst (`updated_at` van het project blijft gelijk).
- Slepen om de volgorde te wijzigen kan later zonder migratie (`position` staat er al).
- P1d vult `github_issue_number` en koppelt open/gesloten aan `done_at`.

## Aanvulling: prompt genereren (P1c)

- De knop "Prompt genereren" in de takenlijst maakt in de SPA (zonder backend) een Markdown-prompt met code, naam,
  status, prioriteit, voortgang, omschrijving, open en afgeronde taken (als `- [ ]`/`- [x]`, met `(#n)` voor GitHub-issues)
  en een opdracht om de bijgewerkte takenlijst in hetzelfde formaat terug te geven. Die gaat naar het klembord;
  lukt dat niet, dan verschijnt de tekst geselecteerd in een tekstvak.
- Eenrichting: het antwoord verwerk je voorlopig zelf. De terugweg komt met de MCP-koppeling (P5).

## Wijziging 2026-12-09: prompt genereren vervalt

- De knop "Prompt genereren" is weggehaald (besluit Daniël). Een algemene projectprompt lost geen concreet ticket op,
  en sinds de MCP-koppeling (ADR 0019) leest Claude het project en de taken zelf. Er was geen backend of migratie voor.

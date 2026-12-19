# ADR 0056: Elke taak is een melding, scherm Taken

- Status: geaccepteerd (Daniël 2026-12-19: "Elke melding/taak moet hetzelfde zijn", keuze "C + A": scherm Taken met filterchips en dezelfde chips op het projectbord)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0055 (stap 1, één tabel), 0028 (meldingen via MCP), 0031 (takenbord), 0037 (taken voor bouwers), 0053 (PWA)

## Context

Na stap 1 stond alles in één tabel, maar een gewone taak had nog geen status zoals een melding, geen gesprek in
`report_comments` en geen schermafbeeldingen. Er waren twee gesprekken (`project_task_comments` en `report_comments`),
twee schermen (Meldingen en het bord) en twee reeksen MCP-tools.

## Besluit

- **Elke taak heeft een meldingstatus.** `project_tasks.status` is verplicht (standaard `accepted`). Migratie 0035
  vult hem voor bestaande taken: klaar → `done`, wacht → `question`, bezig → `building`, anders `accepted`.
  Bord en melding blijven in gelijke pas: `TaskStatus::applyTo` en de GitHub-sync zetten ook `status` (alleen als de
  huidige status niet al bij de bordkolom past, dus "PR open" blijft bij "bezig"); `ReportTasks::applyBoard` zet
  omgekeerd de bordkolom bij een statuswijziging.
- **Wie heeft hem gemeld?** `reporter_id` leeg = eigen taak van de eigenaar of GitHub-issue. Zo'n taak heeft geen
  soort of prioriteit, wacht met "vraag open" op niemand (`waitingOn` is leeg) en mag zonder versie op klaar. Een taak die
  een melder indiende volgt zijn gesprek zoals voorheen: geen slepen naar een andere kolom, niet bewerken, niet
  afvinken (`refuseGithubTask` kijkt nu naar `reporter_id`, niet meer naar `report_id`).
- **Eén gesprek.** De regels van `project_task_comments` zijn naar `report_comments` verhuisd (zelfde id's, soort
  `comment`), de tabel is weg. `comment_count` telt de `comment`-regels en wordt bij elke reactie bijgewerkt. De
  endpoints `/tasks/{id}/comments` zijn weg; de SPA gebruikt `/api/reports/{id}` voor elke taak.
- **Eén tekst.** De kolom `body` is samengevoegd in `description` (lengte 10000, ook voor `add-task` en de takenroutes).
  `Report::body` leest en schrijft `description`.
- **Eén paneel, één scherm.** Elk kaartje op het bord opent het paneel met het gesprek (`ReportConversation`), met
  code en statuspil. De route `/meldingen` heet nu `/taken` (oude paden sturen door; routenamen `reports` blijven). Het
  scherm Taken toont alle taken van alle projecten die de gebruiker mag zien, met chips **Alles**, **Wacht op jou**,
  **Van melders** en **Klaar**; dezelfde chips staan boven elk projectbord (`TaskChips`, `fitsChip`). Alles, Wacht op jou en
  Van melders tonen open taken, Klaar de afgesloten (op het bord ook in de Klaar-kolom).
- **Teller "meldingen" per project** telt alleen taken van melders; menu-teller en `waiting_on_you` ongewijzigd.
- **MCP.** De request-tools werken op elke taak (`TAK-nnnn` of id). De taaktools zijn aliassen: `comment-task` is
  `comment-request`, `link-task-pr` is `link-pr` (taak wordt "PR open"), `get-task` en `list-tasks` tonen alle taken met
  `code` en `request_status`; `set-task-status` verplaatst een eigen taak (en zet de meldingstatus mee) en weigert een
  taak van een melder. Aantal tools gelijk (31), onder de paginagrens van 50. MCP-server 1.15.0.
- **PWA.** Gebruikt dezelfde API's: Meldingen heet daar Taken en toont ook gewone taken; onderdeel `reports` blijft
  zo heten (`X-Pwa-Part`).

## Gevolgen

- Migratie 0035 is niet terug te draaien. Oude MCP-clients die `comment-task` gebruikten krijgen een ander antwoord
  (`request`, `task`, `status` in plaats van `comment`); namen en argumenten blijven.
- Leden en bouwers die een project zien, zien nu ook de gewone taken van de eigenaar in het scherm Taken en kunnen er
  reageren (zoals op elke melding); wijzigen blijft aan de eigenaar.
- `list-open-requests` toont ook gewone taken en GitHub-issues van het project; bouwers filteren op `reported` niet
  (veld ontbreekt in MCP) maar op status. De 500-grens voor open meldingen telt nu alle open taken.

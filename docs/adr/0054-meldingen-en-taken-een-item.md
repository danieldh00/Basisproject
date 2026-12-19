# ADR 0054: Melding en taak worden één item

- Status: geaccepteerd (Daniël 2026-12-19: "Elke melding/taak moet hetzelfde zijn. Voeg dat gewoon samen", keuze "Echt één item", scherm Taken + filterchips)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0028 (meldingen via MCP), 0031 (takenbord), 0033 (melding als kaartje), 0037 (taken voor bouwers)

## Context

Een melding stond in `reports` en liet een kaartje achter op het bord (`project_tasks.report_id`, ADR 0033). Twee
tabellen, twee gesprekken, twee soorten MCP-tools en een eigen scherm Meldingen naast het bord: dubbel werk bij elke
nieuwe functie en een verschil dat Daniël niet wil zien.

## Besluit

Stap 1 (deze wijziging, migratie 0033, geen gedragswijziging):

- Een melding is een rij in `project_tasks` met dezelfde id als de melding. De oude kaartrijen verdwijnen; commentaar,
  bijlagen, mail- en auditregels wijzen daardoor naar dezelfde id als eerst (hun foreign keys verwijzen nu naar
  `project_tasks`). De tabel `reports` bestaat niet meer.
- `project_tasks` krijgt `number` (TAK-nummer, voor elke taak; bestaande meldingnummers blijven, gewone taken krijgen de
  nummers erna), `reporter_id`, `type`, `priority`, `body`, `page`, `device`, `status`, `version` en `rejection_reason`.
  `status` is leeg voor een gewone taak.
- `project_tasks.report_id` blijft bestaan als berekende kolom (de id van een taak met status), zodat de bordcode die
  vraagt "is dit een melding" ongewijzigd werkt.
- Het model `Report` leest dezelfde tabel met een globale scope op `status IS NOT NULL`; een gewone taak is dus nooit een
  melding. `ReportTasks::applyBoard` zet kolom, afrondtijd en archief op dezelfde rij mee met de status.
- De titel van een melding bevat geen "TAK-0002 · " meer; het bord toont de code los.
- Een vol bord (500 taken) weigert een nieuwe melding; er is geen "melding zonder kaartje" meer.

Stap 2 (volgende wijziging): gewone taken krijgen status, gesprek en schermafbeeldingen zoals een melding; de twee
gespreks- en bijlagetabellen worden één; het scherm Meldingen wordt het scherm Taken over alle projecten met filters
(Alles, Wacht op jou, Van melders, Klaar) en dezelfde filters op het projectbord; de MCP-tools voor meldingen werken
als alias op de taaktools.

## Gevolgen

- De migratie is niet terug te draaien (`down` gooit een fout): de vorige versie kan de samengevoegde tabel niet lezen.
- Oude links met een kaart-id naar een melding bestaan niet meer; de melding-id is nu ook het kaart-id.
- Auditregels bewaren de oude melding-id; die is gelijk gebleven.

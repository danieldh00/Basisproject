# ADR 0040: Volledige meldingen en schermafbeeldingen

- Status: geaccepteerd (Daniël 2026-12-09: "de agent moet de melding zo volledig mogelijk krijgen", geen heen-en-weer
  vragen meer omdat een melding onduidelijk is; melders moeten schermafbeeldingen kunnen toevoegen)
- Datum: 2026-12-09
- Bouwt voort op: ADR 0028 (meldingen via MCP), 0029 (scherm Meldingen), 0033 (meldingen als kaartje)

## Context

Een melder vertelt zijn Claude wat er mis is; die Claude roept `create-request` aan. Een bouwer pakt de melding daarna
op zonder de melder te kennen. Meldingen kwamen binnen als één vrije tekst: menupad, rol, wanneer het klaar is of wat er
niet bij hoort ontbraken vaak, en de bouwer moest terugvragen. Schermafbeeldingen konden alleen bij het aanmaken, zonder
uitleg wat erop staat.

## Besluit

- **Invulregels in de koppeling zelf.** De Claude van de melder draait buiten dit project; de regels staan daarom in
  de instructies van de MCP-server (versie 1.7.0) en in de beschrijving van `create-request`. Elke melder-Claude krijgt
  ze dus vanzelf.
- **Vragen als losse argumenten, één tekst in de database.** `create-request` heeft per vraag een argument
  (`ReportTemplate`): altijd `where`, `role`, `current`, `desired`, `acceptance`, `out_of_scope`, `priority_reason`
  (optioneel `url`, `related`, `description`); bij een bug `steps`, `error`, `when` (optioneel `subject`); bij een wens
  `users`, `must_have`, `fallback`, `design` (optioneel `nice_to_have`, `examples`). `priority` en `device`
  (`telefoon|pc|beide`) zijn verplicht. Ontbreekt een verplicht antwoord, dan maakt de tool niets aan en noemt hij wat
  de Claude nog moet vragen. "Weet ik niet" of "maakt niet uit" is een geldig antwoord: dan kiest de bouwer.
  De antwoorden komen als secties `## Kop` in `reports.body`. Geen nieuwe kolommen: dashboard, kaartje en `get-request`
  tonen alles al, en de vragenlijst kan veranderen zonder migratie. `page` krijgt het begin van `where` als die leeg is.
- **Minstens één schermafbeelding**, of een reden in `no_screenshot_reason` (komt als sectie in de tekst). Per
  afbeelding een korte beschrijving: `screenshots` is een lijst `{image, description}` (alleen base64 blijft werken).
  De beschrijving staat in `report_attachments.title`, verbreed van 80 naar 200 tekens (migratie 0025).
- **Achteraf toevoegen**: MCP-tool `add-request-attachment` (melders) en `POST /api/reports/{report}/attachments` in het
  dashboard (knop "Bestand kiezen" en plakken met Ctrl+V). Alleen de melder of de eigenaar, alleen zolang de melding
  niet klaar of afgewezen is, hoogstens vijf per melding (zoals bij aanmaken). Afbeeldingen gaan door dezelfde
  `ReportImage`-controle (opnieuw opgeslagen met gd) en blijven privé in het dashboard: ze gaan nooit naar GitHub.
- **Aanvullen in de melding zelf**: MCP-tool `update-request` (melder of eigenaar, tot klaar of afgewezen) vervangt
  titel, beschrijving, prioriteit, pagina of apparaat; alleen wat wordt meegegeven. Het kaartje krijgt de nieuwe titel.
- Toevoegen en aanpassen laten de status staan en zetten een regel in het gesprek ("Schermafbeelding toegevoegd: …",
  "Melding aangepast: titel, beschrijving."). Die regels tellen niet als statuswijziging bij het bepalen van de open
  vraag (`ReportThread::isSideNote`), net als "Optie A toegevoegd". Een aanpassing is geen antwoord: een open vraag blijft
  open tot de melder reageert.
- `get-request` zet de beschrijving bij elke afbeelding ("Schermafbeelding: …").

## Gevolgen

- Een oudere melder-Claude die alleen `description` meestuurt krijgt een foutmelding met de ontbrekende vragen. Bewust:
  dat dwingt de volledige melding af.
- Meldingen die in het dashboard zelf worden gemaakt houden het vrije formulier (de eigenaar en leden typen zelf);
  alleen plakken met Ctrl+V is erbij.
- Het maximum van vijf schermafbeeldingen per melding geldt ook voor later toevoegen.

# ADR 0036: Projectenoverzicht met rijen en een eigen pagina per project

- Status: geaccepteerd (Daniël 2026-12-09: "geef me dan een overzicht met de projecten en taken en dan per project een
  taken bord"; mockup optie A "lijst met rijen" gekozen)
- Datum: 2026-12-09
- Vervangt: het projectbord met kolommen per status op `/projecten` (ADR 0031, 0032 voor het bord)
- Bouwt op: ADR 0031 (takenbord per project), ADR 0033 (melding als kaartje), ADR 0035 (open vraag aan de melder)

## Context

Het scherm Projecten was een kanbanbord met een kaart per project. Elk project heeft sinds ADR 0031 zijn eigen
takenbord, dus twee borden boven elkaar: dat van alle projecten zei weinig over de taken, en het takenbord zat achter
een extra klik in een smal paneel.

## Besluit

- **Overzicht** (`/projecten`): één rij per project, als lijst in de bestaande stijl. Per rij code, status, prioriteit,
  naam, live versie en CI (eigenaar), tags, de tellingen te doen / bezig / wacht, open meldingen, "n wacht op jou" en
  de drie belangrijkste open taken. Filterknoppen per status (standaard actief, gepland en wacht) en het tagfilter
  blijven; archief en ongedaan maken ook. De hele rij is een link naar de projectpagina.
- **Volgorde van de belangrijkste taken**: eerst kaartjes van meldingen met een open vraag aan de kijker, dan bezig,
  dan wacht, dan te doen; binnen een groep de volgorde op het bord.
- **Projectpagina** (`/projecten/:id`): kop met terugkoppeling, code, status, versie, naam en tellingen, daaronder het
  takenbord op de volle breedte. Bewerken (`/projecten/:id/bewerken`) en een melding (`/projecten/:id/melding/:reportId`)
  openen als paneel naast het bord; onder 1024 px vervangt het paneel het bord (ADR 0032). Op de telefoon blijft het
  bord één kolom tegelijk.
- **Oude adressen** blijven werken: `/projecten/:id/taken` en `/projecten/:id/taken/melding/:reportId` sturen door
  (links in eerder verstuurde mails). Nieuwe mails bij een open vraag gebruiken het nieuwe adres.
- **API**: `GET /api/projects/summaries` geeft per zichtbaar, niet-gearchiveerd project de tellingen, open meldingen,
  "wacht op jou" en de top 3. Een vast aantal queries, los van het aantal projecten: projecten, tellingen per status
  (gegroepeerd), meldingen (één query), top 3 per project (window-functie `row_number() over (partition by project_id)`)
  en de kaartjes van meldingen. Leden zien alleen gedeelde projecten (toegevoegd aan de allowlist van ADR 0026), een
  bouwer krijgt 403.

## Gevolgen

- Het projectdomein leest meldingen via `ReportTasks` (`overviewFor`, `cardsFor`). Die afhankelijkheid bestond al
  (`ListTasksController`); het domein Report kent het projectoverzicht niet, dus geen cyclus in de code.
- "Wacht op jou" gebruikt dezelfde regel als de teller in het menu (ADR 0035): status "vraag open" en de kijker is de
  melder.
- Geen migratie. `ProjectBoard.vue` en `groupByStatus` zijn weg.

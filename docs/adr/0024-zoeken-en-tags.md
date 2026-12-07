# ADR 0024: Zoeken en tags

- Status: geaccepteerd (opdracht Daniël 2026-12-07 "bouwen maar"; schermindeling optie A gekozen door Daniël 2026-12-07)
- Datum: 2026-12-07
- Volgt op: ADR 0014 (projecten), 0015 (ideeën), 0016 (taken), 0019 (MCP-koppeling)

## Context

Met meer projecten, taken en ideeën wordt terugvinden lastig. Daniël wil één zoekbalk over alles heen en tags om
projecten en ideeën te groeperen (filteren op het bord en in de lijst). De MCP-koppeling moet hetzelfde kunnen.

## Besluit

- **PostgreSQL `pg_trgm`, geen zoekdienst.** Eén migratie (0016) zet de extensie aan en legt GIN-trigramindexen op
  naam/titel en omschrijving van projecten, ideeën en taken. Een kolom matcht als hij de term bevat (`ILIKE`, met
  `%`, `_` en `\` letterlijk) of als een woord er sterk op lijkt (`<%`, word similarity), zodat een tikfout nog vindt.
  Volgorde: begint met de term, bevat de term, daarna gelijkenis. Een code (`PRJ-0003`, `prj3`, `IDE-7`) zoekt op nummer
  en staat bovenaan. Full-text search (`tsvector`) bewust niet: korte titels, gemengd Nederlands/Engels en
  half getypte woorden werken met trigrammen beter, zonder taalconfiguratie. Een trigramindex helpt `ILIKE` pas vanaf
  3 tekens; een term van 2 tekens leest de tabellen helemaal. Met de huidige aantallen is dat geen probleem; wordt het
  traag, dan het minimum naar 3 tekens zetten.
- **Eén endpoint `GET /api/search`** (`q` minimaal 2 tekens of minstens één tag, `tags[]`, `types[]`, `archived`,
  `limit` tot 50; let op: `archived=1` betekent hier "archief meenemen", bij `/api/projects` en `/api/ideas` "alleen het archief"). Antwoord per soort `{ items, more }`. Elk domein zoekt in zijn eigen dienst (`ProjectSearch`,
  `IdeaSearch`); het domein `Search` voegt samen. Taken worden gevonden binnen de projecten die het filter toelaat,
  met hun project erbij. Vaste aantallen queries, ongeacht het aantal treffers.
- **Tags** in tabel `tags` (naam uniek, kleine letters, letters/cijfers/streepjes, hooguit 30 tekens; na NFC, dus samengestelde tekens
  zonder voorgecomponeerde vorm (combining marks) worden bewust geweigerd, wat voor Nederlands en Engels niet uitmaakt; kleur uit een
  vaste lijst van zes) met koppeltabellen `project_tag` en `idea_tag`. Een tag ontstaat door hem bij een project of
  idee te typen (veld `tags` bij aanmaken en bijwerken, hooguit 10, vervangt de lijst). Beheren via `/api/tags`:
  lijst met gebruik, hernoemen, kleur wijzigen, verwijderen (de koppelingen vervallen, projecten en ideeën blijven).
  Taken krijgen geen eigen tags: een tagfilter op taken kijkt naar het project.
  Een tag hernoemen of verwijderen via `/api/tags` is tagbeheer en verandert `updated_at` van de gekoppelde items niet;
  alleen het wijzigen van de tags van een item zelf telt als wijziging van dat item. Een taakresultaat heeft geen eigen
  `archived`-veld: taken van gearchiveerde projecten komen alleen terug met `archived=1`.
- **Filteren op tags** op de lijst-endpoints (`tags[]`, alle tags moeten erop staan). Het bord en de ideeënlijst
  filteren in de browser, omdat de lijst daar al geladen is. Het filter op de API blijft wel staan: de lijsten zijn
  nu begrensd op 500, en zodra er paginering komt moet het filter op de server gebeuren. Ook `/api/tags` geeft
  hooguit 500 tags, zonder melding; bij groei een `more`-vlag toevoegen zoals bij zoeken.
- **Idee omzetten naar project** neemt de tags van het idee mee naar het nieuwe project.
- **MCP-tool `search`** (alleen lezen) met dezelfde dienst en dezelfde invoerregels.
- **Schermen** volgens optie A uit de mockup (canvas in de thread): zoekveld in de kopbalk (sneltoets `/`), resultaten
  per soort met pijltjes en Enter, Enter zonder keuze opent `/zoeken` met alle resultaten (ook archief) en tagfilter
  in het adres; tags als chips op kaart en rij; tagfilter boven bord en lijst; beheren op `/tags` (lijst + zijpaneel).

## Gevolgen

- Geen nieuwe dependency; `pg_trgm` is een trusted extension die de migratierol zelf mag aanzetten.
- Samenvoegen van tags (twee namen tot één) zit er nog niet in; hernoemen naar een bestaande naam geeft 422.
- Bij veel meer data (tienduizenden rijen) blijft dit snel dankzij de indexen; een aparte zoekdienst is pas nodig
  als er ook bestanden of externe bronnen doorzocht moeten worden.

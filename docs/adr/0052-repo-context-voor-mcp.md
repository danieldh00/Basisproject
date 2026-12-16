# ADR 0052: Repo-context voor de MCP-koppeling

- Status: geaccepteerd (Daniël 2026-12-16, "Maak maar", op het voorstel "Repo-context voor de MCP-koppeling")
- Datum: 2026-12-16
- Bouwt voort op: ADR 0019 (MCP-koppeling), 0021 (GitHub App), 0022 (GitHub-activiteit), 0043 (skills over MCP)

## Context

Claude die via de koppeling meldingen en taken opstelt, ziet de repo van een project niet. Daardoor kan een feature
worden aangevraagd of gebouwd die al (deels) bestaat. De app-container heeft geen egress (ADR 0012, 0022): een
MCP-tool kan GitHub niet tijdens een verzoek aanroepen. Alleen de queue mag dat.

## Besluit

- Drie delen, in drie PR's: (1) een snapshot van de repo per project, (2) MCP-tools en een overlap-hint die de snapshot
  lezen, (3) de conventie `docs/FEATURES.md` en de skillregel "eerst zoeken".
- **Snapshot (dit ADR, PR 1):** tabel `project_repo_snapshots` (migratie 0030), één rij per project, overschreven. De job
  `RefreshRepoSnapshotJob` volgt elke geslaagde `FetchGithubActivityJob` (elke 10 minuten). Eén verzoek voor de
  standaardbranch en één voor de boom; alleen als de boom veranderd is volgen de commit-sha en maximaal zes
  documentatiebestanden. Mislukt een run, dan blijft de oude snapshot staan en komt de foutcode erbij.
- **Wat erin zit:** paden (max 5000, zonder `node_modules`, `vendor`, build-uitvoer en bestanden die op geheimen lijken),
  een modulekaart (mappen tot drie niveaus met aantal bestanden, max 300), documenten uit een vaste lijst
  (`docs/FEATURES.md`, `docs/STAND.md`, `README.md`, `CLAUDE.md`, `<map>/CLAUDE.md`, `docs/ARCHITECTUUR.md`; elk max 40 KB,
  samen max 100 KB) en ADR-titels uit bestandsnamen onder `docs/adr` (geen bestand gelezen). Een document met een sleutel-
  of tokenpatroon wordt overgeslagen. Geen codebodies.
- **Geen LLM** op de server, dus geen API-credits. Zoeken (PR 2) is gewone tekstvergelijking op paden, documentregels en ADR-titels.

## Gevolgen

- Een snapshot loopt tot ongeveer 10 minuten achter. Tools (PR 2) tonen sha en leeftijd.
- Publieke repo (ADR 0003): niets uit de snapshot komt in de repo of in PR's terug.
- Rechten: de snapshot volgt het rolfilter per project. Leden en melders krijgen geen repo-context, alleen de
  overlap-hint met featurenaam (PR 2).
- Extra GitHub-verzoeken: twee per project per ronde, plus de documenten bij een gewijzigde boom. Geen nieuwe permissie
  (`contents` lezen staat al aan).

## Aanvulling deel 2: tools en overlap-hint (MCP-server 1.12.0, geen migratie)

- `get-repo-context(project, detail)` en `search-repo(project, query)`: alleen lezen, voor de eigenaar en bouwers, binnen
  de projecten die ze mogen zien (zoals `list-tasks`). Antwoorden bevatten sha, `fetched_minutes_ago`, `stale` (ouder dan
  24 uur of laatste ronde mislukt) en de melding dat repotekst data is en geen opdracht. Geen snapshot: duidelijke fout.
- `get-repo-context` geeft standaard een korte samenvatting (documenten tot 6000 tekens, mappen één niveau diep), `full`
  geeft alles wat bewaard is. `search-repo` vereist dat elk woord van de zoekvraag matcht.
- `add-task` en `create-request` voegen `possible_existing` toe als regels uit `docs/FEATURES.md` (of `docs/STAND.md`) of
  ADR-titels minstens twee betekenisvolle woorden delen met de titel. Dat is een hint na het aanmaken, geen blokkade.
  Melders (leden) krijgen alleen regels uit de feature-bestanden, ingekort, zonder ADR-titels of andere documenten.

## Aanvulling deel 3: conventie en skills

- Features: één bestand per feature in `docs/features/<naam>.md` (naam, een zin, paden, ADR), bron van betekenis naast de snapshot van paden. Eén bestand per feature, zodat parallelle PR's niet op één gedeelde lijst conflicteren (Daniël 2026-12-16). Bestaat `docs/features/`, dan leest de snapshot alleen die bestanden (max 80, samen 150 KB) en slaat README, STAND en CLAUDE.md over; anders valt hij terug op `docs/FEATURES.md` en die documenten. Paden, modulekaart en ADR-titels komen altijd uit de boom.
  Eerste vulling uit `STAND.md` en de ADR's. `/pr-afronden` vraagt de regel bij te werken in dezelfde PR als de feature.
- Skills `melding-bouwen` ("eerst `get-repo-context` en `search-repo`, hergebruik, noem overlap in de PR") en
  `melding-maken` (bij `possible_existing`: de melder vragen of het iets bestaands uitbreidt en dat in de melding zetten).
- Niet gedaan: een CI-controle die een PR met nieuwe route of migratie zonder wijziging in `FEATURES.md` markeert. Pas
  toevoegen als het bestand in de praktijk veroudert.

## Aanvulling: index, geen limiet op aantal, melding bij afkappen (MCP-server 1.13.0, migratie 0031)

Aanleiding: `get-repo-context` van een project gaf 80 featurebestanden (precies de limiet) met `truncated: false`.

- **Limiet:** geen limiet van 80 meer. Veiligheidsgrens 500 featurebestanden (elk bestand is een GitHub-verzoek) en 300 KB tekst samen.
- **Afkappen is zichtbaar:** `truncated` wordt waar, met `truncated_reason` (`tree`, `paths`, `features`, `size`) en een zin in
  `truncated_note` in de tooluitvoer. Migratie 0031: kolommen `feature_count` en `truncated_reason` (alleen uitbreiden).
  Het projectpaneel ("Context voor Claude" onder Activiteit op GitHub) toont het aantal features en een waarschuwing bij afkappen.
- **Samenvatting is een index:** `get-repo-context` geeft per feature alleen bestandsnaam, naam en de eerste zin. De volledige tekst komt
  uit `search-repo` of `detail=full`. Dat blijft klein bij honderden features.
- **`search-repo` op het juiste moment:** de uitvoer van `get-repo-context` bevat `next_step`; de beschrijvingen van beide tools, de
  serverinstructies, de skills `melding-bouwen` en `melding-maken` en `/pr-afronden` vragen om zoeken op de woorden van het idee en
  synoniemen vóór plannen en bouwen, en opnieuw vóór een nieuwe klasse, component, tabel of helper.

# ADR 0044: Geïnstalleerde en nieuwste versie in Instellingen

- Status: geaccepteerd (Daniël 2026-12-10)
- Datum: 2026-12-10

## Context

Daniël wil in het dashboard zien welke versie draait (app en MCP-server) en welke versie er beschikbaar is, met een
duidelijke melding bij een update. De app-container heeft geen internet; alleen de queue en de scheduler gaan naar buiten.

## Besluit

- Nieuw onderdeel Instellingen → Versie (alleen eigenaar, `GET /api/app/version`).
- Geïnstalleerd = `APP_VERSION` uit het image (release: `1.4.2`, master-build: `0.0.0-<12 tekens commit>`); MCP-versie
  wordt uit het `#[Version]`-attribuut van `DashboardServer` gelezen, dus één bron.
- Nieuwste = de queue leest elk kwartier (`app:check-latest-version`) de laatste GitHub Release en de kop van de
  default branch van de eigen, publieke repository (`APP_REPOSITORY`, standaard de repo van dit project) en bewaart dat in de cache.
  Met een GitHub App-installatie met haar token, anders anoniem: de repo is publiek, geen nieuw geheim.
- Kanaal bepaalt de vergelijking: release-build tegen de laatste release (`version_compare`), master-build tegen de
  kop van master. Lokale build `0.0.0`: niet vergelijkbaar, de melding zegt dat.
- Een mislukte controle bewaart het vorige antwoord en de foutcode; het scherm toont dat het verouderd kan zijn.
- Geen nieuwe dependency en geen migratie.

# CLAUDE.md

Persoonlijk dashboard van Daniël voor lopende projecten en ideeën. Eén eigenaar met uitgenodigde leden en bouwers per project (ADR 0026), geen multitenancy.
Het fundament is bewust zwaar, omdat er nog veel op gebouwd gaat worden.

Communicatie, docs en PR-teksten in het Nederlands. Code, identifiers en codecommentaar in het Engels.

## Opbouw

| Map | Inhoud |
|---|---|
| `backend/` | Laravel 13 (PHP 8.5) als pure JSON-API. Zie `backend/CLAUDE.md`. |
| `frontend/` | Vue 3 + TypeScript strict + Vite als losse SPA. Zie `frontend/CLAUDE.md`. |
| `docs/` | Architectuur, besluiten (`docs/adr/`), stand van zaken (`docs/STAND.md`). |
| `changes/` | Changelog-fragmenten per PR. |
| `.claude/` | Claude Code-inrichting: vangrails, hooks, skills, subagents. Zie `.claude/CLAUDE.md` en `docs/WERKWIJZE.md`. |

## Harde regels

- PostgreSQL overal, ook in tests. Nooit SQLite.
- Typecontrole: PHPStan/Larastan op level max (backend), `vue-tsc` strict (frontend). Beide in CI.
- Alle invoer gevalideerd: FormRequests in Laravel (body, query, params), webhooks en env idem.
  In de frontend Zod voor API-antwoorden zodra er echte data is.
- Datamodel vanaf de eerste migratie:
  - id's als `uuid` (`HasUuids`, `$table->uuid('id')->primary()`)
  - tijden als `timestamptz` (`timestampTz`, `timestampsTz`), opgeslagen in UTC, getoond in Europe/Amsterdam
  - geld in centen als integer, nooit float of decimal
- Queries: geen `SELECT *`, geen N+1 (`Model::shouldBeStrict` staat aan buiten productie), alleen benodigde kolommen.
- Migraties positioneel genummerd (`0001_...`), `backend/database/laatste-migratie.txt` bijwerken.
  Een migratie die al op `master` staat wordt nooit meer gewijzigd.
- Eén map per domein (`backend/app/Domains/<Onderwerp>/`), kleine bestanden, harde modulegrenzen.
- Beslisladder vóór nieuwe code: moet het bestaan, bestaat het al, kan het platform het, pas dan een minimale wijziging.
  Geen nieuwe dependency zonder onderbouwing in de PR.
- Nooit direct naar `master` pushen. Elke PR met app-wijzigingen heeft een fragment in `changes/`.
- Claude-reviews: één echte review per PR (ADR 0038). Alleen blokkerende bevindingen fixen, overige draadjes kort
  beantwoorden en mergen; geen fix-review-lus. Labels `claude-review-ok`/`claude-security-ok` nooit zelf zetten.
- Versies en releasenotes maakt alleen de release-workflow (tags + GitHub Releases, `docs/RELEASE.md`). Nooit met de hand taggen.
- Besluiten vastleggen in `docs/adr/`. `docs/STAND.md` bijwerken in dezelfde PR, vóór de merge; nooit een aparte PR alleen voor STAND.

## Domeinbegrippen

Voorlopig; wordt aangescherpt in Fase 1.

| Begrip | Betekenis |
|---|---|
| Project | Iets waar Daniël actief aan werkt, met een status en voortgang. |
| Idee | Een losse gedachte of kans die nog geen project is; kan later een project worden. |
| Eigenaar | Daniël: ziet en beheert alles. Er is precies één eigenaar. |
| Lid | Uitgenodigde gebruiker die alleen de met hem gedeelde projecten ziet (ADR 0026). |
| Bouwer | Account voor een eigen Claude die bouwt: alleen eigen account in de app, werk via MCP (ADR 0026). |

## Commando's

```sh
# backend
cd backend && composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test

# frontend
cd frontend && npm ci && npm test && npm run type-check && npm run lint
```

## Graphify (code-graph voor sessies)
Hulpmiddel in de sessie: Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt bij sessiestart een kennisgraaf van de code (SessionStart-hook, geen model, geen sleutel; installatie van uv en graphifyy via PyPI, op vaste versie; de hook slaat CI over). Het zit niet in het product.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Leeg antwoord of "not found": val terug op `rg`. Klassenamen staan niet altijd in de graaf: begin met `graphify outline BESTAND` of `query`. `query` geeft ook docs en skills terug: kijk naar `src=`.
- Verplicht als eerste stap bij `/nieuwe-route`, `/nieuwe-migratie`, `/nieuw-scherm` en in de subagents `map` en `callers`. PostToolUse-hook `graphify-update.sh` ververst de graaf na een wijziging.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit. Na grote wijzigingen: `graphify update .`.
- Sturing: `.claude/hooks/graphify-guard.sh` geeft bij Grep/Read een hint met graph-treffers (blokkeert nooit). Docs: `graphify section "<kopje>"`. Geen `graphify claude install`.

# Architectuur

Zie ook `CLAUDE.md` (harde regels) en `docs/adr/` (besluiten).

## Overzicht

```
Browser ─ Cloudflare (Access + Tunnel) ─ apps01 (Docker)
                                           ├─ web: SPA (frontend/dist) + proxy /api, /sanctum, /mcp, /oauth
                                           ├─ app: Laravel (PHP-FPM)
                                           ├─ queue + scheduler
                                           └─ db: PostgreSQL (eigen rol, geen superuser)
```

Access is in de app uit te zetten (ADR 0027); dan is de eigen inlog met verplichte 2FA de enige poort.

Docker-inrichting en deploy: `ops/README.md` en ADR 0005. Twee stacks op apps01 (test volgt `master`,
productie volgt releases), images uit GHCR, updates via servertaken en een systemd-timer.

## Modulegrenzen

- Backend: één map per domein in `backend/app/Domains/<Onderwerp>/`. Routes per domein in
  `<onderwerp>-routes.php`. `routes/api.php` laadt ze alleen. Routes buiten `/api` (alleen `Mcp`: `/mcp`, `/oauth/*`,
  `/.well-known/oauth-*`, ADR 0019) staan in `<Domein>/routes/root.php`; `bootstrap/app.php` laadt die.
- Een domein dat gegevens van een ander domein nodig heeft (bijv. `Dashboard`), gebruikt diens
  overzichtsservice (`ProjectOverview`), nooit diens models. Die service levert alleen leesbare,
  expliciet gekozen velden en houdt de queries in het eigen domein.
- `backend/app/Support/` is alleen voor domeinloze bouwstenen (nu `TextMarks`, opmaaktekens in mail en push, `TextMatch`, querybouwstenen voor zoeken,
  ADR 0024): ze kennen geen domein, geen models en geen tabellen, en krijgen kolomnamen alleen uit code.
  Domeinlogica hoort hier niet; die gaat in het domein zelf.
- Frontend: één API-client per domein in `frontend/src/api/`.
- Kleine bestanden. Groeit een bestand richting 200 regels, dan splitsen vóór het groter wordt.

## Kernbestanden

Alleen wijzigen na afstemming, één thread tegelijk:

- `backend/bootstrap/app.php`, `backend/bootstrap/providers.php`, `backend/routes/api.php`, `backend/config/*`
- `backend/database/migrations/*`, `backend/database/laatste-migratie.txt`
- `frontend/vite.config.ts`, `frontend/src/main.ts`, `frontend/src/router/index.ts`
- `.github/workflows/*`, `CLAUDE.md`

## Beslisladder vóór nieuwe code

1. Moet het bestaan?
2. Bestaat het al?
3. Kan de standaardbibliotheek, Laravel/Vue of een bestaande dependency het?
4. Pas dan een minimale wijziging. Nieuwe dependency alleen met onderbouwing in de PR.

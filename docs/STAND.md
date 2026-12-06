# Stand van zaken

Bijwerken na elke gemergde PR.

## Gedaan

- `master` als default branch.
- P0.1 Basissetup (PR 1): Laravel 13-API (`backend/`), Vue 3-SPA (`frontend/`), PostgreSQL in tests,
  PHPStan level max, Pint, ESLint strict, CI en Claude code/security review.
- Fase 1-opzet en pakketplan goedgekeurd op 2026-12-06 (inclusief afwijkingen en keuzes).
- P0.2 CI-uitbreiding: coverage-drempel 80% (backend en frontend), gitleaks, Trivy + SBOM, CodeQL, Dependabot.
- P0.4 Claude Code-inrichting (PR 4): vangrails met tests, SessionStart/PostToolUse/pre-push-hooks, skills,
  subagents, workflow `guards`, `docs/WERKWIJZE.md`.
- P0.5 Frontend-fundament (PR 3): API-client met Zod-validatie en Sanctum-CSRF (`frontend/src/api/`),
  Playwright e2e/layout (1440 en 375 px)/axe met eigen workflow `e2e.yml`, layout-shell volgens ontwerp C
  ("Bord per status", ADR 0007) met zelfgehoste IBM Plex Sans. Actie Daniël: `e2e` verplicht maken in de ruleset.

## Volgende

| Pakket | Thread | Stand |
|---|---|---|
| P0.3 Release-workflow | A | volgt na P0.2 |
| P0.6 Auth en beveiliging | A | na P0.3 |
| P0.7 Docker en deploy | B | in review; auth-afhankelijke go-live-punten wachten op P0.6 |
| P0.8 Beheer | A | na P0.7 |

P0 staat volledig vóór de eerste feature (P1 Projecten).

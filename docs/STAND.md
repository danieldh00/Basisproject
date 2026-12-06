# Stand van zaken

Bijwerken na elke gemergde PR.

## Gedaan

- `master` als default branch.
- P0.1 Basissetup (PR 1): Laravel 13-API (`backend/`), Vue 3-SPA (`frontend/`), PostgreSQL in tests,
  PHPStan level max, Pint, ESLint strict, CI en Claude code/security review.
- Fase 1-opzet en pakketplan goedgekeurd op 2026-12-06 (inclusief afwijkingen en keuzes).
- P0.2 CI-uitbreiding (PR 2): coverage-drempel 80%, gitleaks, Trivy + SBOM, CodeQL, Dependabot;
  Claude-reviews op het abonnementstoken (ADR 0004).
- P0.3 Release: fragmenten in `changes/`, check `version-must-increase`, tags + GitHub Releases (ADR 0006).

## Volgende

| Pakket | Thread | Stand |
|---|---|---|
| P0.4 Claude Code-inrichting | B | in uitvoering |
| P0.5 Frontend-fundament | C | in uitvoering (mockup met 3 opties eerst) |
| P0.6 Auth en beveiliging | A | volgende |
| P0.7 Docker en deploy | B | na P0.4 |
| P0.8 Beheer | A | na P0.7 |

P0 staat volledig vóór de eerste feature (P1 Projecten).

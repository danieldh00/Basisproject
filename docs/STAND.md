# Stand van zaken

Bijwerken na elke gemergde PR.

## Gedaan

- `master` als default branch.
- P0.1 Basissetup (PR 1): Laravel 13-API (`backend/`), Vue 3-SPA (`frontend/`), PostgreSQL in tests,
  PHPStan level max, Pint, ESLint strict, CI en Claude code/security review.
- Fase 1-opzet en pakketplan goedgekeurd op 2026-12-06 (inclusief afwijkingen en keuzes).
- P0.2 CI-uitbreiding (PR 2): coverage-drempel 80% (backend en frontend), gitleaks, Trivy + SBOM, CodeQL, Dependabot;
  Claude-reviews op het abonnementstoken (ADR 0004).
- P0.5 Frontend-fundament (PR 3): API-client met Zod-validatie en Sanctum-CSRF (`frontend/src/api/`),
  Playwright e2e/layout (1440 en 375 px)/axe met eigen workflow `e2e.yml`, layout-shell volgens ontwerp C
  ("Bord per status", ADR 0007) met zelfgehoste IBM Plex Sans.
- P0.4 Claude Code-inrichting (PR 4): vangrails, hooks, skills, subagents, check `guards`.
- Claude-reviews ook op Dependabot-PR's (PR 12); `TRUSTED_PROXIES='*'` werkt als wildcard (PR 15).
- P0.3 Release (PR 11): fragmenten in `changes/`, check `version-must-increase`, tags + GitHub Releases (ADR 0006).
  Dependabot gegroepeerd per ecosysteem. Actie Daniël: ruleset-JSON opnieuw importeren (version-must-increase, guards, e2e).
- P0.7 Docker en deploy (PR 13, ADR 0005): images `basisproject-app` (PHP 8.5-FPM) en `basisproject-web` (Caddy + SPA) op GHCR
  via workflow `images` (rooktest + Trivy vóór taggen), compose-stack met twee DB-rollen, servertaken 0001-0003 met
  systemd-timer, tunneltoken als geheim. Go-live-afvinklijst in `docs/GO-LIVE.md`; eerste installatie volgens `ops/README.md`.
  Actie Daniël: `images` als verplichte check in de ruleset (`docs/GITHUB-INSTELLINGEN.md`).
- Installatie vanaf de Proxmox-host (servertaken 0004/0005): één script richt apps01 in, hergebruikt de bestaande
  cloudflared-container (`TUNNEL_MODE=shared`, ADR 0005-aanvulling). Draait die met host-netwerk, dan op verzoek (`--loopback`)
  (web alleen op 127.0.0.1). Actie Daniël: deze uitzondering op "geen hostpoorten" bevestigen of afwijzen.

## Volgende

| Pakket | Thread | Stand |
|---|---|---|
| P0.6 Auth en beveiliging | A | volgende |
| P0.8 Beheer | A | na P0.6 |

P0 staat volledig vóór de eerste feature (P1 Projecten).

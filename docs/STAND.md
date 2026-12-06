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
- P0.6 Auth en beveiliging (PR 19, ADR 0009): Fortify headless onder `/api/auth` (inloggen, TOTP-2FA met herstelcodes,
  wachtwoord wijzigen met HIBP), rate limits met lockout in het audit log, sessies versleuteld/Secure/strict, andere sessies
  vervallen na wachtwoordwijziging, noodrem `auth:revoke-sessions` / `auth:reset-2fa`, domein `Audit`, Nederlandse teksten,
  `docs/beveiliging/ASVS-L2.md`. Check `images` in de ruleset-JSON: **actie Daniël: ruleset opnieuw importeren**.
- 2FA verplicht op alle API-routes, `two_factor_enabled` in `/api/me` (PR 24; voor de SPA, PR 23 van thread C).
- Audit-aanvullingen (PR 25): mislukte wachtwoordbevestiging gelogd, `audit_log` append-only voor rol `app` (migratie 0006).
- Mail via Microsoft Graph (PR MAILPR, ADR 0012): mailer `graph` via de databasewachtrij, beveiligingsmail na elke wijziging
  van inloggegevens, `mail:test`. **Actie Daniël:** app-registratie in Entra ID (ops/README.md).

## Volgende

| Pakket | Thread | Stand |
|---|---|---|
| P0.8 Beheer | A | back-ups/hersteltest/gezondheid in PR 22; daarna audit M0 |
| SPA inloggen en 2FA | C | PR 23 |

P0 staat volledig vóór de eerste feature (P1 Projecten).

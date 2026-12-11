# .claude/CLAUDE.md

Claude Code-inrichting van dit project. Werkwijze voor mensen en agents: `docs/WERKWIJZE.md`.

| Pad | Inhoud |
|---|---|
| `settings.json` | permissies (allow: test, lint, typecheck, lezende git), hooks, vastgezette plugin |
| `hooks/guard.mjs` | PreToolUse-vangrails; één regel per bestand in `hooks/rules/` |
| `hooks/lint-file.mjs` | PostToolUse: ESLint (frontend) of Pint (backend) op het net bewerkte bestand |
| `hooks/graphify-start.sh`, `hooks/graphify-update.sh` | Graphify: graph bouwen bij sessiestart; PostToolUse ververst hem na een wijziging (achtergrond, max 1 per 30 s). Beide slaan CI over en blokkeren nooit. De hooks staan ook in `scripts/graphify-install.sh` (Windows: `.ps1`, start dezelfde bash): wijzig een hook dus in beide |
| `hooks/graphify-guard.sh` | PreToolUse (Bash\|Grep, Read\|Glob) en SessionStart `compact`: hint met graph-treffers via `graphify hook-guard`; blokkeert nooit, stil zonder graph of in CI. Ook in `scripts/graphify-install.sh` |
| `hooks/session-start.sh` | SessionStart: git hooks, testdatabase, `TEST_DATABASE_URL`, `npm ci`, `composer install` |
| `hooks/__tests__/` | `node --test`-tests; elke regel heeft een eigen testbestand (afgedwongen door `guard.test.mjs`) |
| `skills/` | `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/pr-afronden` |
| `agents/` | subagents `map`, `callers`, `tests`, `design` |

## Regels

- Hooks in plain Node (ESM, `.mjs`, JSDoc) zonder dependencies; draaien op Node 22+.
- Nieuwe vangrail: bestand in `hooks/rules/` met `name` en `check(input)`, registreren in `guard.mjs`,
  test in `hooks/__tests__/<regel>.test.mjs`. Zonder test faalt `guard.test.mjs`.
- Een vangrail die terecht iets blokkeert omzeil je niet; pas de aanpak aan of stem af met Daniël.
- `other-projects.local.txt` en `settings.local.json` zijn lokaal en staan in `.gitignore`.

# AGENTS.md

Instructions for other AI tools. Content equals CLAUDE.md; on a difference CLAUDE.md wins.

Daniël's personal dashboard for running projects and ideas. One user, no multitenancy.
The foundation is deliberately heavy, because a lot will be built on it.

Communication, docs and PR texts in Dutch. Code, identifiers and code comments in English.

## Layout

| Folder | Contents |
|---|---|
| `backend/` | Laravel 13 (PHP 8.5) as a pure JSON API. See `backend/CLAUDE.md`. |
| `frontend/` | Vue 3 + TypeScript strict + Vite as a standalone SPA. See `frontend/CLAUDE.md`. |
| `docs/` | Architecture, decisions (`docs/adr/`), current state (`docs/STAND.md`). |
| `changes/` | Changelog fragments per PR. |
| `.claude/` | Claude Code setup: guardrails, hooks, skills, subagents. See `.claude/CLAUDE.md` and `docs/WERKWIJZE.md`. |

## Hard rules

- PostgreSQL everywhere, tests included. Never SQLite.
- Type checking: PHPStan/Larastan at level max (backend), `vue-tsc` strict (frontend). Both in CI.
- All input validated: FormRequests in Laravel (body, query, params), same for webhooks and env.
  In the frontend, Zod for API responses once there is real data.
- Data model from the first migration:
  - ids as `uuid` (`HasUuids`, `$table->uuid('id')->primary()`)
  - times as `timestamptz` (`timestampTz`, `timestampsTz`), stored in UTC, shown in Europe/Amsterdam
  - money in cents as integer, never float or decimal
- Queries: no `SELECT *`, no N+1 (`Model::shouldBeStrict` is on outside production), only the columns needed.
- Migrations numbered by position (`0001_...`), update `backend/database/laatste-migratie.txt`.
  A migration already on `master` is never changed.
- One folder per domain (`backend/app/Domains/<Topic>/`), small files, hard module boundaries.
- Decision ladder before new code: must it exist, does it exist already, can the platform do it, only then a minimal change.
  No new dependency without justification in the PR.
- Never push directly to `master`. Every PR with app changes has a fragment in `changes/`.
- Versions and release notes come only from the release workflow (tags + GitHub Releases, `docs/RELEASE.md`). Never tag by hand.
- Record decisions in `docs/adr/`. Update `docs/STAND.md` in the same PR, before the merge; never a separate PR just for STAND.
- Text that reaches AquaTech builders/reporters via MCP (tool descriptions, server instructions, skills, tool output) is English; the user talks Dutch, the skills make Claude translate what it writes to the dashboard.

## Domain terms

Provisional; to be sharpened in Phase 1.

| Term | Meaning |
|---|---|
| Project (Project) | Something Daniël actively works on, with a status and progress. |
| Idea (Idee) | A loose thought or opportunity that is not a project yet; can become a project later. |
| Owner (Eigenaar) | The only user of the dashboard (Daniël). |

## Commands

```sh
# backend
cd backend && composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test

# frontend
cd frontend && npm ci && npm test && npm run type-check && npm run lint
```

# CLAUDE.md

Daniël's personal dashboard for running projects and ideas. One owner with invited members and builders per project (ADR 0026), no multitenancy.
The foundation is deliberately heavy, because a lot will be built on it.

Communication, docs and PR texts in Dutch. Code, identifiers and code comments in English.

## Layout

| Folder | Contents |
|---|---|
| `backend/` | Laravel 13 (PHP 8.5) as a pure JSON API. See `backend/CLAUDE.md`. |
| `frontend/` | Vue 3 + TypeScript strict + Vite as a standalone SPA. See `frontend/CLAUDE.md`. |
| `docs/` | Architecture, decisions (`docs/adr/`), current state (`docs/STAND.md`). |
| `docs/features/` | One short file per existing feature, read by Claude over MCP to avoid building things twice. Add or update the file in every feature PR (one file per feature, so PRs do not conflict). |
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
- Claude reviews: one real review per PR (ADR 0038). Fix blocking findings only, answer other threads briefly
  and merge; no fix-review loop. Never set the labels `claude-review-ok`/`claude-security-ok` yourself.
- Versions and release notes come only from the release workflow (tags + GitHub Releases, `docs/RELEASE.md`). Never tag by hand.
- Record decisions in `docs/adr/`. Update `docs/STAND.md` in the same PR, before the merge; never a separate PR just for STAND.
- Text that reaches AquaTech builders/reporters via MCP (tool descriptions, server instructions, skills, tool output) is English; the user talks Dutch, the skills make Claude translate what it writes to the dashboard.

## Domain terms

Provisional; to be sharpened in Phase 1.

| Term | Meaning |
|---|---|
| Project (Project) | Something Daniël actively works on, with a status and progress. |
| Idea (Idee) | A loose thought or opportunity that is not a project yet; can become a project later. |
| Owner (Eigenaar) | Daniël: sees and manages everything. There is exactly one owner. |
| Member (Lid) | Invited user who only sees the projects shared with them (ADR 0026). |
| Builder (Bouwer) | Account for a Claude that builds: only its own account in the app, work via MCP (ADR 0026). |

## Commands

```sh
# backend
cd backend && composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test

# frontend
cd frontend && npm ci && npm test && npm run type-check && npm run lint
```

## Graphify (code graph for sessions)
Session tool: Graphify (`graphifyy`, pinned version in `.claude/hooks/graphify-start.sh`) builds a knowledge graph of the code at session start (SessionStart hook, no model, no key; installs uv and graphifyy from PyPI at the pinned version; the hook skips CI). It is not part of the product.
- `graphify def NAME`, `graphify callers NAME`, `graphify importers FILE`, `graphify outline FILE`, `graphify query "question"` give file:line without broad greps. Empty answer or "not found": fall back to `rg`. Class names are not always in the graph: start with `graphify outline FILE` or `query`. `query` also returns docs and skills: check `src=`.
- Mandatory first step for `/nieuwe-route`, `/nieuwe-migratie`, `/nieuw-scherm` and in the subagents `map` and `callers`. PostToolUse hook `graphify-update.sh` refreshes the graph after a change.
- `graphify-out/` is in `.gitignore` and is never committed. After big changes: `graphify update .`.
- Guidance: `.claude/hooks/graphify-guard.sh` gives a hint with graph hits on Grep/Read (never blocks). Docs: `graphify section "<heading>"`. No `graphify claude install`.

## External search and research: Firecrawl
- Use the Firecrawl connector by default for external data and research: web search, reading pages, structured data (Alexandria), developer docs, papers and legislation. So not WebSearch, WebFetch or the `web-fetch` agent.
- If the Firecrawl tools are deferred, load them first with ToolSearch (query `firecrawl`). Pass the same instruction to subagents that search externally.
- Fall back to other web tools only when Firecrawl is missing, fails or does not fit (page behind a login, local page). Say so in one line.
- Never put customer names, personal data, internal hostnames or secrets in queries or in `objective`.

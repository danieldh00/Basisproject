# CLAUDE.md

Daniël's personal dashboard for running projects and ideas. One owner, plus invited members and builders per project
(ADR 0026). No multitenancy. The foundation is deliberately heavy, because a lot is built on it.

Language: docs, UI and PR texts in Dutch. Code, identifiers, code comments and everything written for Claude (`CLAUDE.md`
files, `.claude/`, MCP texts) in English.

## Layout

| Folder | Contents |
|---|---|
| `backend/` | Laravel 13 (PHP 8.5), pure JSON API. Rules: `backend/CLAUDE.md`. |
| `frontend/` | Vue 3 + TypeScript strict + Vite, standalone SPA. Rules: `frontend/CLAUDE.md`. |
| `ops/` | Docker images, compose, server tasks. Rules: `ops/CLAUDE.md`. |
| `docs/` | `ARCHITECTUUR.md` (module boundaries, core files), `adr/` (decisions), `STAND.md` (what each PR delivered, newest on top), `WERKWIJZE.md` (workflow). |
| `docs/features/` | One short file per existing feature, also read by Claude over MCP so nothing is built twice. |
| `changes/` | One release-notes fragment per PR with app changes. |
| `.claude/` | Hooks, skills and subagents. Rules: `.claude/rules/claude-setup.md`. |

## Hard rules

- The repository is public: no hostnames, IP addresses, secrets, personal data or names of Daniël's other projects in
  files, commits or PRs.
- PostgreSQL everywhere, tests included. Never SQLite.
- PHPStan/Larastan at level max (backend) and `vue-tsc` strict (frontend); both run in CI.
- Validate all input: FormRequests for body, query and params, and the same for webhooks and env. The frontend validates
  every API response with Zod.
- Data model: ids are `uuid`, times are `timestamptz` stored in UTC and shown in Europe/Amsterdam, money is whole cents as
  integer (never float or decimal).
- Queries select only the columns they need: no `SELECT *`, no N+1.
- Migrations are numbered by position (`0001_...`). One that is on `master` never changes; add a new one.
- One folder per domain, small files, hard module boundaries.
- Decision ladder before new code: must it exist, does it exist already, can the platform or an installed dependency do it,
  and only then a minimal change. A new dependency needs its reason in the PR.
- A PR per change, never a push to `master`. Turn on auto-merge yourself; do not wait for Daniël to merge.
- Every PR gets one real Claude review (ADR 0038). Fix only blocking findings, answer and resolve the other threads, then let
  it merge. Never set the labels `claude-review-ok` or `claude-security-ok` yourself.
- Tags, versions and release notes come only from the release workflow (`docs/RELEASE.md`).
- In the same PR, before the merge: the feature file in `docs/features/`, a line in `docs/STAND.md`, and an ADR for a decision.
- Visual work starts with a mockup with 3 options; build after Daniël chose.

## Terms

| Term | Meaning |
|---|---|
| Project | Something Daniël actively works on, with a status and progress. |
| Idea (Idee) | A loose thought that is not a project yet; can become one. |
| Request (Melding) | A bug or wish. A request and a task are one item with one code, `TAK-0001`. |
| Owner (Eigenaar) | Daniël: sees and manages everything. There is exactly one owner. |
| Member (Lid) | Invited user who sees only the projects shared with them. |
| Builder (Bouwer) | Account for a Claude that builds: works via MCP, sees only its own account in the app. |

## Commands

```sh
# backend (one test: php artisan test --filter=<name>)
cd backend && composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test

# frontend (one test: npx vitest run <path>)
cd frontend && npm ci && npm test && npm run type-check && npm run lint

# guardrails
node --test ".claude/hooks/**/*.test.mjs"
```

## Graphify

A code graph for sessions, built at session start (not part of the product, `graphify-out/` is never committed).
`graphify def NAME`, `callers NAME`, `importers FILE`, `outline FILE`, `query "question"` and `section "<docs heading>"`
answer with file:line and cost far less context than a broad grep, so start there when you look for code you do not know
yet. Class names are sometimes missing: use `outline` or `query`, and fall back to `rg` on an empty answer.

## External research: Firecrawl

Use the Firecrawl connector for web search, reading pages, developer docs, papers and legislation, not WebSearch, WebFetch
or the `web-fetch` agent. Its tools can be deferred: load them with ToolSearch (query `firecrawl`), and tell a subagent that
searches externally the same. Use another web tool only when Firecrawl fails or does not fit (a page behind a login, a local
page), and say so in one line. Never put customer names, personal data, internal hostnames or secrets in a query or in
`objective`.

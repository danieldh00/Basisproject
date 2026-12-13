# .claude/CLAUDE.md

Claude Code setup of this project. Working method for people and agents: `docs/WERKWIJZE.md`.

| Path | Contents |
|---|---|
| `settings.json` | permissions (allow: test, lint, typecheck, read-only git), hooks, pinned plugin |
| `hooks/guard.mjs` | PreToolUse guardrails; one rule per file in `hooks/rules/` |
| `hooks/lint-file.mjs` | PostToolUse: ESLint (frontend) or Pint (backend) on the file just edited |
| `hooks/graphify-start.sh`, `hooks/graphify-update.sh` | Graphify: build the graph at session start; PostToolUse refreshes it after a change (background, max 1 per 30 s). Both skip CI and never block. The hooks also live in `scripts/graphify-install.sh` (Windows: `.ps1`, starts the same bash): so change a hook in both |
| `hooks/graphify-guard.sh` | PreToolUse (Bash\|Grep, Read\|Glob) and SessionStart `compact`: hint with graph hits via `graphify hook-guard`; never blocks, silent without a graph or in CI. Also in `scripts/graphify-install.sh` |
| `hooks/session-start.sh` | SessionStart: git hooks, test database, `TEST_DATABASE_URL`, `npm ci`, `composer install` |
| `hooks/__tests__/` | `node --test` tests; every rule has its own test file (enforced by `guard.test.mjs`) |
| `skills/` | `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/pr-afronden` |
| `agents/` | subagents `map`, `callers`, `tests`, `design` |

## Rules

- Hooks in plain Node (ESM, `.mjs`, JSDoc) without dependencies; run on Node 22+.
- New guardrail: file in `hooks/rules/` with `name` and `check(input)`, register in `guard.mjs`,
  test in `hooks/__tests__/<rule>.test.mjs`. Without a test `guard.test.mjs` fails.
- A guardrail that rightly blocks something is not bypassed; change the approach or check with Daniël.
- `other-projects.local.txt` and `settings.local.json` are local and in `.gitignore`.

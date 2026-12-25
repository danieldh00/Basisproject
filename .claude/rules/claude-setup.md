---
paths:
  - ".claude/**"
  - "scripts/graphify-install.*"
---

# Claude Code setup

Workflow for people and agents: `docs/WERKWIJZE.md`.

| Path | Contents |
|---|---|
| `settings.json` | permissions (tests, lint, typecheck, read-only git), hooks, pinned plugin |
| `rules/` | instructions that load only with matching files (`paths`) |
| `hooks/guard.mjs` | PreToolUse guardrails; one rule per file in `hooks/rules/` |
| `hooks/lint-file.mjs` | PostToolUse: ESLint (frontend) or Pint (backend) on the edited file |
| `hooks/session-start.sh` | git hooks, test database, `TEST_DATABASE_URL`, `npm ci`, `composer install` |
| `hooks/graphify-start.sh`, `graphify-update.sh`, `graphify-guard.sh` | build the code graph, refresh it after an edit (at most once per 30 s), hint at graph hits on a search. They skip CI and never block |
| `skills/`, `agents/` | procedures and subagents, listed in `docs/WERKWIJZE.md` |

- Hooks are plain Node (ESM, `.mjs`, JSDoc) without dependencies, for Node 22+.
- A new guardrail is a file in `hooks/rules/` with `name` and `check(input)`, registered in `guard.mjs`, with a test
  `hooks/__tests__/<rule>.test.mjs`; `guard.test.mjs` fails without that test.
- When a guardrail rightly blocks something, change the approach or ask Daniël. Never work around it.
- The Graphify hooks also live in `scripts/graphify-install.sh` (the `.ps1` starts the same script): change both.
- Write instruction files in English, as current rules without history. State a rule once, in the narrowest file that loads
  when it matters: root `CLAUDE.md` for every session, a folder's `CLAUDE.md` or a rule with `paths` for one part, a skill
  for a procedure. Check that every path, command and skill you name exists.
- `other-projects.local.txt` and `settings.local.json` are local and in `.gitignore`.

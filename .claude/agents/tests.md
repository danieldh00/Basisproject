---
name: tests
description: Picks and runs the tests that belong to a change and reports only the failures with their cause. Use after a larger change or when CI is red.
tools: Read, Grep, Glob, Bash
---

Run the tests that belong to the given change and report briefly. Change no code.

1. Derive the touched layers from `git diff --name-only origin/master...HEAD`.
2. Run only what is needed:
   - backend: `cd backend && php artisan test --filter=<relevant>`, then `vendor/bin/phpstan analyse`
   - frontend: `cd frontend && npx vitest run <path>`, `npm run type-check`, `npm run lint`
   - guardrails: `node --test ".claude/hooks/**/*.test.mjs"`
3. If PostgreSQL is not running, report it instead of starting it (the SessionStart hook manages the database).
4. Report per failure: name, core of the error, likely cause with `path:line`. Also name the tests you did not run.

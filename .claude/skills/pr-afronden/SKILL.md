---
name: pr-afronden
description: Finish a branch into a merged PR, with local checks, changes fragment, docs, PR text, reviews and auto-merge. Use before every PR.
---

# Finish a PR

1. Locally green for what you touched:
   - backend: `php artisan test`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`
   - frontend: `npm test`, `npm run type-check`, `npm run lint`
   - guardrails: `node --test ".claude/hooks/**/*.test.mjs"`
   - project names: `node scripts/check-project-names.mjs origin/master`
2. Fragment for a change in `backend/` or `frontend/`: `changes/<short-name>.md`. The release workflow makes the tag and the
   release from it; never do that by hand.
   ```md
   ---
   bump: patch   # major | minor | patch
   ---

   Eén zin in het Nederlands over wat er voor de gebruiker verandert.
   ```
3. Docs, in this PR:
   - `docs/features/<name>.md` for a new, changed or dropped feature (name, one sentence, paths, ADR). Claude reads these files
     over MCP to prevent double work.
   - `docs/STAND.md`: one line on top of the list. The file is long, so read only the first lines (`head -5`).
   - `docs/adr/NNNN-<topic>.md` for a decision, `docs/GITHUB-INSTELLINGEN.md` for a manual GitHub step.
4. PR text in Dutch following `.github/pull_request_template.md`: what and why, what you reused, the checklist filled in
   honestly, a reason for each new dependency.
5. Turn on auto-merge right after opening; do not wait for Daniël to merge.
6. Reviews (ADR 0038): fix only blocking findings (bug, security, broken build or tests, a hard rule). Answer the other
   threads briefly and resolve them yourself: an unresolved thread blocks the merge. After a passed review the workflow skips
   later pushes with the labels `claude-review-ok` and `claude-security-ok`; never set those yourself.
7. A change to `.github/workflows/claude-*.yml` goes in its own PR: the reviews cannot pass on it, so Daniël merges it.

# GitHub-instellingen (handmatig door Daniël)

Repo-instellingen kan Claude vanuit de cloudomgeving niet wijzigen. Deze lijst is de bron van waarheid.

## Secrets (Settings → Secrets and variables → Actions)

| Secret | Waarvoor | Hoe |
|---|---|---|
| `ANTHROPIC_API_KEY` | Claude code review en Claude security review | Sleutel uit console.anthropic.com, met Claude Code-gebruik ingeschakeld |

## GitHub App

- De Claude GitHub App moet op deze repo geïnstalleerd zijn: https://github.com/apps/claude

## Ruleset op `master` (Settings → Rules → Rulesets)

- Verplichte checks: `test`, `typecheck`, `lint`, `build`, `Claude code review`, `Claude security review`.
  Later aangevuld met coverage, e2e/layout, axe, version-must-increase, gitleaks en trivy (pakket P0).
- 0 approvals, reviewdraadjes moeten opgelost zijn.
- Block force pushes, Restrict deletions.
- Geen bypass-lijst.

## Overig

- Settings → General: Allow auto-merge aan.
- Settings → Advanced Security: Secret scanning en Push protection aan.

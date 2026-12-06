# GitHub-instellingen (handmatig door Daniël)

Repo-instellingen kan Claude vanuit de cloudomgeving niet wijzigen. Deze lijst is de bron van waarheid.

## Secrets (Settings → Secrets and variables → Actions)

| Secret | Waarvoor | Hoe |
|---|---|---|
| `CLAUDE_CODE_OAUTH_TOKEN` | Claude code review en Claude security review | Token van je Claude-abonnement: `claude setup-token` |

## Dependabot-secrets (Settings → Secrets and variables → Dependabot)

Dependabot-PR's zien de Actions-secrets niet, alleen deze lijst.

| Secret | Waarvoor | Hoe |
|---|---|---|
| `CLAUDE_CODE_OAUTH_TOKEN` | Claude-reviews op Dependabot-PR's | Dezelfde waarde als het Actions-secret |

## GitHub App

- De Claude GitHub App moet op deze repo geïnstalleerd zijn: https://github.com/apps/claude

## Ruleset op `master` (Settings → Rules → Rulesets)

- Verplichte checks: `test`, `typecheck`, `lint`, `build`, `coverage`, `secrets`, `trivy`,
  `codeql (javascript-typescript)`, `codeql (actions)`, `Claude code review`, `Claude security review`.
  Later aangevuld met e2e/layout, axe en version-must-increase. Importeerbare versie: `docs/github/ruleset-master.json`.
- 0 approvals, reviewdraadjes moeten opgelost zijn.
- Block force pushes, Restrict deletions.
- Geen bypass-lijst.

## Overig

- De repo is publiek (ADR 0003). Settings → Actions → General: "Require approval for all external contributors".
- De ruleset staat als importeerbare JSON in `docs/github/ruleset-master.json`.

- Settings → General: Allow auto-merge aan.
- Settings → Advanced Security: Secret scanning en Push protection aan.

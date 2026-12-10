# ADR 0044: CI overslaan bij wijzigingen aan alleen documenten

- Status: geaccepteerd (Daniël 2026-12-10: een klein irrelevant bestand zoals STAND hoeft geen nieuwe CI; geldt voor
  alle niet-technische bestanden)
- Datum: 2026-12-10

## Context

Een PR met alleen `docs/STAND.md` (of een conflict daarin na een merge van `master`) startte toch tests, e2e,
images en scans. Dat kost tijd en verbruik zonder winst.

## Besluit

- Elke zware workflow (`ci`, `e2e`, `images`, `security` (alleen `trivy`), `semgrep`, `codeql`) heeft een job
  `changes` die bij een pull request de gewijzigde bestanden ophaalt via de GitHub-API. Zijn dat alleen `*.md` in de root,
  `docs/**` en `changes/**`, dan slaan de zware jobs over.
- Een job die met `if` wordt overgeslagen telt voor de verplichte checks van de ruleset als geslaagd. Een
  `paths-ignore` op workflowniveau zou de checks op "verwacht" laten hangen en de merge blokkeren; dat gebruiken we dus niet.
- Bij CodeQL (matrix) slaan de stappen over in plaats van de job, zodat de checknamen `codeql (…)` kloppen.
- Altijd volledig: pushes naar `master`, schema en handmatige starts. `version-must-increase`, `guards` en
  `secrets` (gitleaks) blijven ook bij documentwijzigingen draaien; ze zijn licht en bewaken fragment, PR-tekst en geheimen.
- De Claude-reviews zijn niet aangepast: een wijziging aan `claude-*.yml` kan hun check niet halen (ADR 0004). Ze
  slaan latere pushes al over na het label `claude-review-ok` / `claude-security-ok` (ADR 0038).

## Gevolgen

- Een docs-only PR is binnen enkele minuten groen.
- Een bestand buiten root-`*.md`, `docs/` en `changes/` (dus ook `backend/resources/mcp-skills/*/SKILL.md`, die de app uitlevert, en `.github/`, `.claude/`) start altijd de volledige CI.

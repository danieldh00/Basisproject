# ADR 0003: Repository publiek

- Status: geaccepteerd
- Datum: 2026-12-06

## Context

De standaard schrijft een privérepo voor. Rulesets op een privérepo vereisen een betaald GitHub-plan.
Daniël koos ervoor de repo publiek te maken en publiek te houden, in plaats van GitHub Pro te nemen.

## Besluit

De repo is publiek. Dit is een **afwijking van de standaard**.

## Gevolgen

- Code, workflows en beveiligingsopzet zijn openbaar. Beveiliging mag dus nooit afhangen van geheimhouding van code.
- Nooit geheimen, hostnamen, IP-adressen of interne paden van apps01 of het thuisnetwerk in de repo, issues of PR-teksten.
  Configuratie daarvan staat alleen op apps01 en in GitHub Secrets.
- Secret scanning en push protection zijn gratis beschikbaar en staan aan.
- CodeQL is gratis beschikbaar; opnemen in P0 (de standaardregel "geen CodeQL" ging uit van een privérepo).
- Claude-reviews draaien alleen voor PR's vanaf branches in deze repo, niet vanaf forks (zie de `if` in de workflows).
- GitHub Actions: Settings → Actions → "Require approval for all external contributors" aanzetten.

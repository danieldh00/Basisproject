# ADR 0006: Releases via tags en GitHub Releases

- Status: geaccepteerd (keuze Daniël, 2026-12-06)
- Datum: 2026-12-06

## Context

De standaard laat de release-workflow versie, CHANGELOG en releasenotes genereren, met een PAT die alleen
Contents R/W heeft. De ruleset op `master` heeft geen bypass, dus een workflow kan daar niets direct naar pushen.

## Besluit

- De versie is de laatste tag `vX.Y.Z`, verhoogd met de grootste bump uit de fragmenten die sindsdien zijn toegevoegd.
- De release-workflow maakt alleen een tag en een GitHub Release met de notes. Er is geen `VERSION`- of
  `CHANGELOG.md`-bestand in de repo; de changelog is de lijst GitHub Releases.
- `RELEASE_TOKEN` is een fine-grained PAT met alleen Contents R/W.

## Gevolgen

- **Afwijking van de standaard**: geen CHANGELOG-bestand in de repo.
- Geen bot-PR's en geen extra Claude-reviews per release.
- De app krijgt zijn versie bij de image-build uit de tag (P0.7).

## Aanvulling 2026-12-28 (audit B-043)

De release start niet meer op de push naar `master`, maar op de geslaagde CI-run daarvan (`workflow_run`), en tagt precies de
commit die CI testte. Zo komt een combinatie van twee PR's die samen niet passen niet in productie. Een rode of afgebroken
run kost niets: de volgende groene run telt alle fragmenten sinds de laatste tag mee.

# ADR 0047: Versienummers ook op de teststack

- Status: voorgesteld (Daniël 2026-12-10, "werken we niet met versienummers, commitnummers vind ik niet handig")
- Datum: 2026-12-10

## Context

De teststack volgde `:master`, dat bij elke merge naar master opnieuw werd gebouwd. Instellingen → Versie toonde daardoor
een commitnummer (`0.0.0-<sha12>`). Daniël wil versienummers zoals v1.4.2.

## Besluit

- De tag `:master` wordt alleen gezet door de build van een releasetag (`v*.*.*`), dus elke image op de teststack heeft
  een echt versienummer. Een push naar master bouwt en controleert nog steeds en krijgt alleen `:sha-…`.
- `release.yml` tagt bij elke merge met een `changes/`-fragment (ADR 0006), dus de teststack loopt hooguit één build achter
  op master. Een merge zonder fragment (docs, CI) komt pas mee bij de volgende release.
- De pagina toont `v<versie>`. Een ontwikkelbuild toont `ontwikkelbuild (commit <sha>)` als kleine uitzondering.

## Gevolgen

- De teststack krijgt pas een genummerde image bij de eerstvolgende release na deze wijziging.
- Productie (`:stable`) verandert niet.

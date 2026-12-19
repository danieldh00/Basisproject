# ADR 0056: Projectstatus volgt activiteit

- Status: geaccepteerd (Daniël 2026-12-19, "Ja doe dat")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0014 (projecten), 0016 (voortgang uit taken), 0022 (GitHub-activiteit), 0023 (activiteitsoverzicht)

## Context

"Actief" was een handmatige status. Alleen Hardlooptool stond erop, terwijl AquaTech dagelijks werk had. Het percentage
(afgevinkte taken / alle taken) toonde bij een project dat doorloopt 100% en zegt dan niets.

## Besluit

- **Status volgt activiteit.** Nieuwe kolom `projects.status_auto` (migratie 0035, standaard waar). Elk uur
  (`projects:auto-status`, `ProjectAutoStatus`) wordt een project actief bij een wijziging in de laatste 14 dagen: het
  project zelf, een taak (nieuw, bewerkt, afgerond) of een commit of pull request op GitHub. Een actief project zonder
  activiteit gaat naar "Gepauzeerd". Gepland en gepauzeerd worden alleen actief; een project gaat nooit automatisch terug
  naar gepland. "Klaar" en gearchiveerde projecten blijven staan. De job zet de status met de query builder, zodat
  `updated_at` (bordvolgorde) niet verschuift en de job zichzelf niet als activiteit telt.
- **Handmatig wint.** Een status die de gebruiker kiest (app, MCP `update-project`, aanmaken met status) zet `status_auto`
  uit. In het projectformulier staat "Automatisch" (aan: statusveld uit, geen status verstuurd); MCP kent `status_auto`
  om het weer aan te zetten.
- **Percentage alleen waar het iets zegt.** Een actief project met taken toont "N open" (en "· M bezig") in plaats van een
  balk en percentage; voortgang blijft voor gepland, gepauzeerd, klaar en projecten zonder taken (handmatige waarde).
  Geen API-wijziging: de SPA beslist via `showsProgress()`; `progress` blijft in de API.

## Gevolgen

- Bestaande projecten volgen direct de activiteit (default aan): een handmatig actief project zonder activiteit in 14
  dagen wordt bij de eerste run "Gepauzeerd". Wie dat niet wil, kiest de status zelf.
- De 14 dagen (`ProjectAutoStatus::ACTIVE_DAYS`) staan los van `ProjectActivity::STALL_DAYS` (zelfde waarde, ander doel:
  die markeert stilstand in het weekoverzicht).

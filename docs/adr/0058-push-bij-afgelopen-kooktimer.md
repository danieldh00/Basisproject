# ADR 0058: Push als een kooktimer afloopt

- Status: geaccepteerd (Daniël 2026-12-19: "Push als timer afloopt is goed")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0053 (PWA en Web Push), ADR 0054 (receptentracker)

## Context

Een stap-timer in de kookmodus loopt in de telefoon. Is het scherm uit of de app dicht, dan hoor je niets. Een iOS Live
Activity kan niet vanuit een PWA (ActivityKit is alleen native). Web Push kan wel, en de infrastructuur staat er al.

## Besluit

- **De server plant de push.** De telefoon meldt alleen "timer gestart" (`POST /api/recipes/timers` met recept, stap en
  resterende seconden) of "gestopt" (`DELETE` zelfde route). De server rekent het eindtijdstip zelf uit, dus een klok
  die niet klopt op de telefoon maakt niet uit.
- **Vertraagde queue-job** (`SendCookTimerJob`, `delay` = resterende seconden). Zo komt de push ook als de app dicht is.
  Bij afloop gaat het bericht via `PushNotifier` (ADR 0053): zelfde rechten (onderdeel Push aan, abonnement aanwezig),
  zelfde verzending en retries.
- **Annuleren zonder tabel.** Een vertraagde job kan niet uit de queue gehaald worden. Elke planning bewaart daarom een
  token in de cache (`cook-timer:<gebruiker>:<recept>:<stap>`); de job verstuurt alleen als zijn token nog het huidige
  is. Pauze, reset of opnieuw starten haalt of vervangt het token, dus een eerdere job doet niets. Geen migratie.
  Wordt de cache leeggemaakt, dan vervalt een lopende push stil; de timer in de app blijft gewoon werken.
- Alleen eigenaar (recept-routes, `RestrictMembers`). Pushen is best effort: faalt het plannen, dan merkt de kok niets
  behalve dat de push uitblijft.
- Bericht: titel "Timer klaar: <recept>", tekst "Stap N: <staptekst>", tikken opent de kookmodus op die stap en
  hoeveelheid. Tag per recept en stap: een nieuwe push vervangt de vorige.

## Niet gedaan

- iOS Live Activity (native app nodig, Apple Developer-account).
- Scherm aan houden bestond al (Wake Lock); herinnering vóór de volgende stap is bewust niet gebouwd.
- Staat de app open op het moment dat de timer afloopt, dan komt de push ook binnen naast de trilling.

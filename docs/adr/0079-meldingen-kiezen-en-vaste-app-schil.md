# ADR 0079: Pushmeldingen per soort kiezen en een vaste schil in de telefoon-app

- Status: geaccepteerd (Daniël 2026-12-22: "ik wil meldingen kunnen bepalen")
- Datum: 2026-12-22
- Bouwt voort op: ADR 0053 (PWA en push), 0073 (Lijstjes)
- Wijzigt: ADR 0073, onderdeel "Push" (lijstwijzigingen gaan niet meer standaard als push de deur uit)

## Context

Push was één schakelaar per toestel. Sinds lijstjes gedeeld worden kreeg iedereen bij elke wijziging van een ander een melding.
Los daarvan bleef de tabbalk op een iPhone niet meer op zijn plek.

## Besluit

- **Elke push heeft een soort** (`PushTopic`): open vragen, te testen, nieuwe taken, storingen, kooktimers, lijstjes. `PushNotifier::notify` eist
  de soort, dus een nieuwe melding zonder schakelaar kan niet.
- **Per gebruiker, niet per toestel** (`push_preferences`, migratie 0053). Aan- en afmelden van een toestel blijft de bestaande knop.
- **Alleen een gemaakte keuze staat in de database.** De rest volgt de standaard in `PushTopic`: alles aan, behalve lijstjes.
- **De gebruiker ziet alleen soorten van onderdelen die hij kan openen**; nieuwe taken zijn alleen voor de eigenaar.
- **De pagina van de telefoon-app scrolt niet meer**, alleen het vlak `.app-scroll` binnen `#app`. Kop en tabbalk staan absoluut in die schil. In iOS
  kan `position: fixed` na het sluiten van het toetsenbord van zijn plek raken (WebKit-bug 297779).

## Gevolgen

- Zonder lijstjespush ververst de service worker de offline kopie van de lijstjes niet meer op de achtergrond; dat gebeurt bij het openen van de app.
- `window.scrollTo` doet niets meer in de telefoon-app: gebruik `scrollToTop()` uit `frontend/src/pwa/scroll.ts`.
- De iPhone-fout is niet nagebootst (geen iOS in de testomgeving). De test bewaakt dat de pagina zelf niet scrolt en de tabbalk blijft staan.
- Kiezen per lijstje is er niet; dat kan later als daar behoefte aan is.

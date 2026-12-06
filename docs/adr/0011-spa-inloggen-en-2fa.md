# ADR 0011: Inloggen en 2FA in de SPA

- Status: geaccepteerd
- Datum: 2026-12-06

## Context

De API (ADR 0009) levert Fortify headless onder `/api/auth`: inloggen, de 2FA-uitdaging, 2FA instellen,
herstelcodes, wachtwoordbevestiging en wachtwoord wijzigen. De SPA moet daar schermen en een sessie
omheen bouwen. 2FA is verplicht. Visueel werk vraagt een mockup met drie opties; Daniël was op dat moment
niet bereikbaar en vroeg om zelf de beste optie te kiezen.

## Besluit

- **Ontwerp:** drie opties voor het inlogscherm op het ontwerpcanvas (A: gecentreerde kaart, B: gesplitst
  met merkvlak, C: kaart met stappenindicator). Claude koos **A**: past bij de rust van "Bord per status"
  (ADR 0007), werkt zonder aanpassing op 375 px en heeft de minste elementen. Daniël kan dit herzien.
- **Sessie:** `src/session.ts` houdt de ingelogde gebruiker (`GET /api/me`) bij. 401 betekent gast; andere
  fouten gaan door, zodat een onbereikbare API niet als uitloggen wordt gezien.
- **Router-guard** (`src/router/guard.ts`): gast op een privé-route naar `/inloggen?terug=<pad>`; ingelogd
  op een publieke route naar het overzicht; eigenaar zonder 2FA naar `/beveiliging` tot 2FA aanstaat.
  `terug` wordt alleen gevolgd als het een intern pad is (geen `//` of `\`: geen open redirect).
  De guard is gemak; de API dwingt 2FA en rechten zelf af.
- **2FA uitzetten zit niet in de SPA.** Een kwijtgeraakte authenticator zonder herstelcodes loopt via de
  noodrem op de server (ADR 0009).
- **QR-code** als `data:`-URI in een `<img>`, nooit via `v-html`: past binnen de CSP (`img-src 'self' data:`)
  en voorkomt HTML-injectie uit het antwoord. Het Zod-schema eist dat `svg` met `<svg` begint.
- **Sessie tijdens gebruik:** de API-client meldt een 401 (behalve bij `/api/me`, inloggen, de 2FA-uitdaging en uitloggen) en een 403 met
  `code: two_factor_required` aan één handler in de router: sessie lokaal wissen en naar `/inloggen?terug=<pad>`,
  of naar `/beveiliging`. Zo blijft de UI gelijk met de server als de sessie elders verloopt.
- **2FA instellen:** na een geslaagde bevestiging staat 2FA aan; de herstelcodes worden apart opgehaald met
  "Opnieuw proberen" bij een fout, zodat de eigenaar niet opnieuw een code hoeft in te voeren.
- **Formulieren** gebruiken `useSubmit` (bezig-status, Nederlandse fout per veld uit 422, dubbelklik genegeerd).

## Gevolgen

- `GET /api/me` moet `two_factor_enabled` leveren (vervolg-PR van thread A op PR 19). Zonder dat veld wijst
  het Zod-schema het antwoord af; deze PR wordt daarom pas na die backend-PR gemerged.
- Nieuwe schermen zijn standaard privé; een publiek scherm krijgt `meta: { public: true }`.
- E2e-mocks kennen drie bezoekers (`owner`, `guest`, `owner-without-2fa`); schermen in `e2e/support/screens.ts`
  kiezen er een.

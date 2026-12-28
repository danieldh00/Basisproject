# ADR 0107: Avondlicht, één donkere stijl voor dashboard en app

Status: aanvaard, 2026-12-25. Vervangt de vormgeving uit ADR 0007 en de plek van de tegels op Start uit ADR 0053.
Het punt "alleen donker, geen schakelaar" is vervangen door ADR 0109.

## Aanleiding

Het dashboard groeide per scherm: `main.css` en `pwa.css` hadden elk een eigen set kleuren, en in de componenten stonden
losse kleuren, hoekrondingen en schaduwen. De eigenaar wil het hele ontwerp mooier. Hij koos uit drie uitgewerkte opties
(Stilleven, Werkblad, Avondlicht) voor Avondlicht: de nachtkleuren van de huispagina.

## Besluit

- Eén set tokens in `frontend/src/assets/tokens.css` voor het dashboard en `/pwa`: donkerblauwe achtergrond, twee lichtere
  vlakken, crème tekst, oranje accent, lettertype Sora. Componenten gebruiken alleen variabelen, nooit een eigen kleur.
- Oranje vulling (klasse `lit`) betekent overal hetzelfde: dit wacht op jou. Een tegel, kaartje of rij krijgt die klasse; de
  tekst erin wordt vanzelf donker.
- Vanaf 720 px is het hoofdmenu een smalle balk links met een icoon en een woord. Op een telefoon blijft het achter "Menu".
- Overzicht en Start in de app gebruiken dezelfde tegels (`TileGrid.vue`), in drie maten. Start toont alleen onderdelen die
  de gebruiker mag openen; de actieve projecten staan eronder.
- Taken toont de groepen als kolommen: Wacht op jou, Te doen, Bezig, Wacht op anderen.
- Alleen donker, geen schakelaar. De huispagina (`/huis`) houdt haar eigen dag- en nachtkleuren in `src/huis/theme.css`.

## Overwogen

- Licht en donker met een schakelaar: elk scherm dan dubbel ontwerpen en controleren. De tokens maken het later mogelijk.
- Scherm voor scherm omzetten: dan staan licht en donker weken door elkaar.
- IBM Plex Sans houden: past minder bij de ronde vormen. `@fontsource/sora` (OFL, zelf gehost) is de enige nieuwe
  afhankelijkheid; Plex blijft voor `/huis`.

## Gevolgen

- De tegels op Start staan niet meer onderaan bij de duim (ADR 0053): er zijn er nu tot zeven, die vullen het scherm.
- Opstartbeelden en de kleur van de statusbalk zijn mee veranderd. Een al geïnstalleerde app op een iPhone kan de oude
  statusbalk houden tot hij opnieuw op het beginscherm wordt gezet.
- Mails houden hun lichte opmaak.

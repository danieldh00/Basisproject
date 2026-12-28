# ADR 0108: Eigen lijst met veelgebruikte wachtwoorden

Status: aanvaard, 2026-12-28. Vervangt de online controle op datalekken uit ADR 0009 en ADR 0027.

## Aanleiding

De controle op gelekte wachtwoorden vroeg een dienst op internet om antwoord. De container `app` heeft bewust geen internet,
dus die controle werkte op de server niet (B-012 uit de audit van 27 december).

## Besluit

- `App\Domains\Auth\NewPassword` is de ene regel voor elk nieuw wachtwoord (wijzigen, uitnodiging, `auth:create-owner`):
  12 tot 72 tekens, niet in `common-passwords.txt` en geen bekend woord met alleen cijfers en tekens eromheen.
- De lijst telt de 10.000 meest gebruikte wachtwoorden van minstens 12 tekens, uit het npm-pakket
  `fxa-common-password-list` 0.0.4 (Mozilla, MPL-2.0). Alleen het bestand is overgenomen, het pakket is geen afhankelijkheid.
- Bestaande wachtwoorden worden niet opnieuw beoordeeld.

## Overwogen

- De container `app` internet geven: dan vervalt een grens die bij een inbraak veel tegenhoudt.
- De controle via de wachtrij laten lopen: het antwoord komt dan pas nadat het wachtwoord is opgeslagen.
- Een veel grotere lijst: meer schijf en geheugen, terwijl de limieten op inloggen en de verplichte 2FA de rest afvangen.

## Gevolgen

- Een wachtwoord dat wel gelekt is maar weinig voorkomt, wordt geaccepteerd. Daarom belooft het scherm alleen dat
  veelgebruikte wachtwoorden worden geweigerd.
- De lijst veroudert langzaam; vernieuwen is het bestand vervangen.

# ADR 0030: Ingelogd blijven

- Status: geaccepteerd (wens Daniël 2026-12-08: "Keep me signed in moet ook een optie zijn")
- Datum: 2026-12-09
- Vult aan: ADR 0009 (Fortify headless), ADR 0027 (eigen inlog met verplichte 2FA als enige poort)

## Context

De sessie verloopt na 120 minuten zonder activiteit (`SESSION_LIFETIME`). Daarna moet je opnieuw inloggen met wachtwoord
én code uit de authenticator-app. Op een eigen telefoon of laptop is dat veel gedoe voor een dashboard dat je vaak even
opent. Sinds ADR 0027 staat Cloudflare Access niet meer voor de app: de eigen inlog is de enige poort, dus "ingelogd
blijven" moet beperkt en intrekbaar zijn.

## Besluit

- **Vinkje "Ingelogd blijven"** op het inlogscherm, standaard uit. We gebruiken Laravels eigen remember-cookie (via
  Fortify: veld `remember`), geen eigen tokenmechanisme.
- **Pas na de volledige inlog**: de keuze wordt bewaard tot de 2FA-stap is gelukt; pas dan komt de cookie. Zonder
  bevestigde 2FA wordt het vinkje genegeerd (anders zou de cookie later neerkomen op inloggen met alleen het wachtwoord).
- **Looptijd 30 dagen, niet verschuivend**: `auth.guards.web.remember` (env `AUTH_REMEMBER_MINUTES`, standaard 43200).
  Gebruik verlengt de cookie niet; na 30 dagen volgt weer een volledige inlog met 2FA.
- **Cookie** met dezelfde vlaggen als de sessie: versleuteld, `HttpOnly`, `Secure`, `SameSite=Strict`. De inhoud bevat
  gebruiker, remember-token en een afgeleide van de wachtwoordhash.
- **Intrekken**:
  - knop **"Overal elders uitloggen"** (Instellingen → Beveiliging, voor elke gebruiker): nieuw remember-token (alle
    cookies ongeldig) en de andere sessies beëindigd; dit apparaat blijft ingelogd. Geen wachtwoordbevestiging (het
    vermindert alleen toegang), wel een limiet van 5 per minuut. Werkt alleen met de sessiedriver `database` (productie); bij een andere driver weigert de route met 503 in plaats van een vals succes. Audit `auth.other_sessions_ended`. MCP-koppeltokens blijven bewust geldig (ze staan niet op het apparaat); die trek je apart in, of samen met alles via de noodrem.
  - **wachtwoord wijzigen** maakt elke cookie ongeldig (de wachtwoordhash zit erin);
  - **uitloggen** vernieuwt het remember-token (Laravel-standaard) en meldt dus ook andere apparaten af die alleen nog
    via de cookie ingelogd zijn;
  - **blokkeren** van een gebruiker en de noodrem `auth:revoke-sessions` wissen het token al (ADR 0026, ADR 0009).
- **Audit**: `auth.login` krijgt `remember: true` bij een inlog met het vinkje en bij elke automatische inlog via de
  cookie, zodat die in het logboek herkenbaar zijn.

## Gevolgen en risico

- Wie een ontgrendeld apparaat met een geldige cookie in handen krijgt, is tot 30 dagen binnen zonder code. Beperking:
  standaard uit, hint "alleen op je eigen apparaat", intrekken via "Overal elders uitloggen" of wachtwoord wijzigen.
- Uitloggen op één apparaat meldt ook de andere "ingelogd blijven"-apparaten af (gedeeld token per gebruiker). Bewust
  geaccepteerd: veilig en eenvoudig; per-apparaat-tokens zouden een eigen tabel vragen.
- Geen migratie: de kolom `users.remember_token` bestaat al.

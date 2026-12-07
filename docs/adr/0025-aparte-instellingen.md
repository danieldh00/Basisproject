# ADR 0025: Aparte sectie Instellingen

- Status: geaccepteerd (keuze Daniël 2026-12-07: optie A "zijmenu links" uit drie mockups)
- Datum: 2026-12-07

## Context

Het hoofdmenu groeide met schermen die je één keer instelt (Koppelingen, Beveiliging) naast de dagelijkse schermen
(Overzicht, Projecten, Ideeën). Bronnen mengde beide: de gegevens per bron én het instellen van de bron en het token.
Er komen meer koppelingen en instellingen bij (AI-koppeling, tags).

## Besluit

- Eén sectie **Instellingen** onder `/instellingen`, met links een eigen zijmenu (op een smal scherm een rij knoppen
  boven de inhoud) en rechts het gekozen onderdeel met dezelfde opbouw als de rest: lijst + zijpaneel.
- Onderdelen nu: Koppelingen (`/instellingen/koppelingen`), Bronnen (`/instellingen/bronnen`, bron toevoegen,
  instellen en token), Tags (`/instellingen/tags`, oud adres `/tags` stuurt door), AI-koppeling (`/instellingen/ai-koppeling`), Account en beveiliging (`/instellingen/beveiliging`).
- **AI-koppeling** (aanvulling op ADR 0019): `GET /api/mcp/clients` toont de OAuth-clients (zoals de Claude-connector)
  die nog een geldig access- of refreshtoken van de eigenaar hebben, met de eerste koppeling en de laatste token-uitgifte
  ("laatst vernieuwd"; per aanroep bijhouden doet Passport niet);
  `DELETE /api/mcp/clients/{id}` trekt alle tokens en wachtende codes van die client in (wachtwoordbevestiging,
  auditregel `mcp.client_revoked`). De clientregistratie blijft staan; opnieuw koppelen vraagt een nieuwe toestemming.
  Geen migratie: alleen de tabellen van Passport. Een nieuw onderdeel = een child-route
  van `/instellingen` en een regel in `SettingsView.vue`.
- Hoofdmenu: Overzicht, Projecten, Ideeën, Bronnen, Instellingen. **Bronnen** in het hoofdmenu toont alleen de
  gegevens (kaarten met collecties, de tabelschermen blijven op `/bronnen/<bron>/<collectie>`), met een knop naar
  "Bronnen beheren".
- Oude adressen blijven werken via redirects: `/koppelingen/...` (ook de terugkeeradressen van een bestaande GitHub
  App uit ADR 0021, met query), `/beveiliging`, `/bronnen/nieuw` en `/bronnen/<bron>`. Een nieuw aangemaakte GitHub
  App krijgt de nieuwe adressen in het manifest.
- De routenamen (`security`, `koppelingen`, `external-source`) bleven gelijk; de 2FA-guard (ADR 0011) werkt dus
  ongewijzigd.

## Gevolgen

- Rustiger hoofdmenu; instellingen op één vindbare plek.
- De redirects voor de oude adressen blijven staan zolang een bestaande GitHub App ze als terugkeeradres heeft.

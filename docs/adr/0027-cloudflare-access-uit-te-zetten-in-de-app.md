# ADR 0027: Cloudflare Access uit te zetten in de app

- Status: geaccepteerd (besluit Daniël 2026-12-07: "Cloudflare Access gaat er uit, we hangen achter MFA")
- Datum: 2026-12-07
- Wijkt af van: ADR 0013 (Access-JWT controleren op de origin) en de standaard "Access + eigen 2FA"

## Context

Een compagnon en een eigen Claude krijgen toegang tot één project (ADR 0026). Access voor elke nieuwe gebruiker inrichten
kost handwerk in Cloudflare, en Daniël wil geen serverwerk meer. Hij kiest ervoor Access voor het dashboard weg te halen:
de eigen inlog met verplichte tweestapsverificatie is dan de enige poort.

De origin controleert de Access-JWT zelf en faalt dicht (ADR 0013). Haalt Daniël de Access-app in Cloudflare weg terwijl
de controle aan staat, dan geeft elk verzoek 403 en komt niemand er meer in, ook hij niet.

## Besluit

- **Schakelaar in de app** (Instellingen → Account en beveiliging, alleen eigenaar): Access-controle aan of uit. Opslag in
  tabel `app_settings` (sleutel `cloudflare_access`), niet in de env, zodat het zonder server kan. Standaard en bij twijfel
  (geen rij, onleesbare waarde, databasefout): aan.
- **Volgorde**: eerst in de app uitzetten, daarna de Access-app in Cloudflare weghalen.
- **Weer aanzetten** kan alleen als het verzoek zelf via Access binnenkomt met een geldige JWT; anders zou de eigenaar zich
  buitensluiten.
- Wijzigen staat achter wachtwoordbevestiging en een limiet, met auditregel `access.check_disabled` / `access.check_enabled`.
- Bewust uit is geen fout: de foutmelding voor health check 0006 geldt alleen als de env leeg is.

## Gevolgen en risico

- Zonder Access is de inlogpagina openbaar. Bescherming: wachtwoordregels met een lijst van veelgebruikte wachtwoorden (ADR 0108), verplichte TOTP, limieten op
  inloggen (per account+IP en per IP) en op 2FA, blokkeren per gebruiker. Aanvullende verharding van de inlog is vervolgwerk.
- De MCP-machinepaden stonden al buiten Access (ADR 0019); daar verandert niets.
- De Access-env (`CF_ACCESS_*`) mag blijven staan; met de schakelaar uit wordt hij niet gebruikt.
- **Geen rollback voorbij deze release** zodra de Access-app in Cloudflare weg is: een oudere release kent `app_settings`
  niet en zet de controle weer aan, dus elk verzoek krijgt 403. Noodroute: deze release (of nieuwer) terugzetten, of de
  `CF_ACCESS_*`-env leegmaken via een servertaak.
- De schakelaar staat 30 seconden in de cache. Bij een cache per container ziet een andere container de wijziging dus
  hooguit 30 seconden later.

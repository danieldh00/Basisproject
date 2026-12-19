# ADR 0053: App voor op de telefoon (PWA onder /pwa)

- Status: geaccepteerd (Daniël 2026-12-19, "is goed maak maar", op het ontwerp "Ontwerp PWA dashboard (/pwa)")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0002 (API + SPA, sessie), 0026 (rollen), 0027 (instellingen in de app), 0032 (mobiele weergave), 0044 (mail bij open vraag)

## Context

Daniël wil op zijn telefoon een installeerbare app met alleen de dingen die hij daar doet, naast het bestaande
dashboard voor de computer. De eisenlijst uit zijn verzoek is leidend.

## Besluit

- **Aparte ingang op dezelfde origin.** `pwa.html` is een tweede Vite-entry met eigen router (base `/pwa/`), eigen
  bundel, `manifest.webmanifest`, iconen, iOS-startafbeeldingen en service worker met scope `/pwa/`. Caddy serveert elk
  `/pwa`-pad dat geen echt bestand is als `pwa.html`. Het bureaublad-dashboard blijft ongemoeid en de app bevat geen
  links ernaar. Zelfde sessiecookie en dezelfde API's; geen tweede auth en geen dubbele businesslogica.
- **Onderdelen (parts):** `start`, `projects`, `reports`, `capture` (alleen mobiel, standaard alleen eigenaar) en `push`.
  "Meer" (account, installeren) is altijd aanwezig zolang de app aan staat. Builders krijgen geen app.
- **Schakelaar en rechten:** opgeslagen in `app_settings` onder sleutel `pwa` (geen migratie): hoofdschakelaar
  (standaard aan) en per onderdeel aan/uit plus de rollen (`owner`, `member`). Nieuw scherm Instellingen → App.
- **Handhaving op de server:** de app stuurt `X-Pwa-Part: <onderdeel>` bij elke aanroep; middleware `RequirePwaPart`
  weigert met 403 `pwa_part_off` als de module of het onderdeel uit staat of de rol niet is gekoppeld. `GET /api/pwa/config`
  geeft de onderdelen die deze gebruiker mag; de tabbalk volgt dat. De bureaubladapp stuurt de header niet en merkt niets.
  Rechten op de data (projectlidmaatschap) blijven bij de bestaande endpoints.
- **Start gebruikt geen eigen endpoint:** projecten- en meldingenlijsten die elke rol al heeft.
- **Offline:** de service worker cachet de app-bestanden bij installeren en API-antwoorden (alleen GET's met de
  onderdeelheader) netwerk-eerst; offline zie je het laatst bekeken antwoord. Schrijven staat offline uit en wordt nooit in
  een wachtrij gezet, zodat niets dubbel kan. De cache wordt gewist bij uitloggen en bij inloggen.
- **Updates:** een nieuwe worker wacht; bij starten en terugkeren naar de app neemt hij over en herlaadt de pagina, behalve
  als een formulier ongeverstuurde invoer heeft: dan verschijnt de balk "Update beschikbaar".
- **Web Push zonder dienst van derden:** eigen versleuteling volgens RFC 8291 (aes128gcm) en VAPID (RFC 8292) op alleen
  PHP's `openssl`, gecontroleerd tegen het voorbeeld uit de RFC (test `WebPushEncryptionTest`). Reden voor eigen code in
  plaats van `minishlink/web-push`: geen nieuwe afhankelijkheid (beslisladder), en de lockfile was in deze omgeving niet
  veilig bij te werken. VAPID-sleutels maakt de app zelf aan (`app_settings`, privésleutel versleuteld met `APP_KEY`).
  Een abonnement mag alleen naar de pushdiensten van browsers (Google, Mozilla, Apple, Microsoft); de job draait in de
  queue, die internet heeft. Migratie 0032 `push_subscriptions`. Triggers: open vraag en nieuwe melding voor de eigenaar.
- **Uitnodigingsmail per gebruiker:** knop in het gebruikerspaneel, mail met link en installatiestappen (`PwaInviteMail`),
  alleen voor wie de app kan gebruiken.

## Gevolgen

- iPhone ondersteunt push alleen voor een app op het beginscherm; de app legt dat uit.
- Een pushbericht bevat de code en titel van een melding (versleuteld onderweg; de pushdienst ziet het niet).
- Een wijziging van de VAPID-sleutel maakt alle abonnementen ongeldig (browsers moeten opnieuw abonneren).
- De iconen en startafbeeldingen komen uit `frontend/scripts/pwa-assets.mjs`; opnieuw draaien als `icon.svg` verandert.

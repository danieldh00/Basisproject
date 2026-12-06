# ADR 0012: Mail via Microsoft Graph over de databasewachtrij

- Status: geaccepteerd (gekozen door Claude tijdens afwezigheid Daniël, 2026-12-06; herzienbaar)
- Datum: 2026-12-06

## Context

Het plan (P0.8) noemt "mail via Microsoft Graph met outbox". De eerste echte toepassing is een melding aan de
eigenaar na elke wijziging van inloggegevens (ASVS 2.2.3 en 2.5.5). De `app`-container heeft bewust geen
internet; alleen `queue` en `scheduler` zitten op `egress`.

## Besluit

- **De databasewachtrij is de outbox.** Geen eigen tabel: `QUEUE_CONNECTION=database` geeft al een duurzame,
  transactionele wachtrij met retries (`$tries`, `$backoff`) en `failed_jobs`. Mails zijn altijd queued
  (`ShouldQueue`, `afterCommit`), dus versturen gebeurt alleen in de queue-container.
- **Eigen transport `graph`** (`app/Domains/Mail/GraphTransport.php`, ~100 regels) in plaats van een extra pakket:
  client-credentials-token (alleen in het geheugen van de worker, niet in de cachetabel) en
  `POST /v1.0/users/{afzender}/sendMail`. Elk antwoord anders dan 202 laat de job falen, zodat hij opnieuw probeert.
  Foutmeldingen bevatten alleen status en Graph-foutcode, nooit de response-body.
- Altijd verzonden als het vaste afzenderpostvak (`MAIL_FROM_ADDRESS`). In Exchange Online beperkt
  **RBAC for Applications** (rol "Application Mail.Send" met een management scope op dat ene postvak) de
  app-registratie; géén tenantbrede `Mail.Send` in Entra.
- Clientgeheim als `secrets/graph_client_secret` (`GRAPH_CLIENT_SECRET_FILE`), alleen gemount in `queue`. Servertaken 0001/0002 maken een lege
  plaatshouder, zodat bestaande stacks blijven starten; tot de registratie bestaat blijft `MAIL_MAILER=log`.
- `php artisan mail:test <adres>` zet een testmail in de wachtrij en test zo het echte pad.

## Gevolgen

- Geen nieuwe dependency en geen migratie.
- Geen overzicht van verzonden mail in de app; wel "Verzonden items" in het afzenderpostvak (`saveToSentItems`).
  Komt er behoefte aan mailhistorie in het dashboard, dan alsnog een tabel.
- Het clientgeheim verloopt (max. 24 maanden): roteren volgens ops/README.md "Mail via Microsoft Graph".
- Bij token-auth (P5) blijft mail ongewijzigd: alles loopt via de wachtrij.

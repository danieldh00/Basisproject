# ADR 0049: Maillog in Instellingen

- Status: voorgesteld (Daniël 2026-12-12, "ik wil in de app zien of mails verstuurd zijn, in de instellingen")
- Datum: 2026-12-12

## Context

Mail gaat via de queue en Microsoft Graph (ADR 0012, 0045). Wie wil weten of een mail echt is vertrokken, moet in de
containerlog of `queue:failed` kijken. Dat past niet bij "alles visueel in de app".

## Besluit

- **Eén rij per verzendpoging** in `mail_log` (migratie 0029): status `sent` of `failed`, ontvangers, onderwerp, korte
  foutmelding, tijd en, als het onderwerp een TAK-code bevat, de melding. Nooit de inhoud van de mail.
- **Vastleggen:** Laravel-event `MessageSent` voor geslaagde mails; mislukte pogingen worden in `GraphTransport` vastgelegd
  vóór de fout doorgaat naar de queue. De queue probeert opnieuw, dus één mail kan meerdere `failed`-regels en daarna één
  `sent`-regel hebben. Het loggen mag de mail nooit laten falen.
- **Scherm:** Instellingen → Maillog, alleen eigenaar (`GET /api/mail-log`, laatste 200, filter `?status=failed`). Link
  naar de melding mag; op het meldingscherm zelf komt niets (te druk).
- **Bewaartermijn:** 90 dagen; `mail:prune-log` draait dagelijks.

## Gevolgen

- Mail via de `log`-mailer wordt ook als `sent` gelogd (Laravel kent daar geen verschil). Sinds PR 105 volgt de standaard
  mailer de geverifieerde koppeling, dus dat komt alleen voor zonder koppeling.
- Ontvangeradressen staan 90 dagen in de database; de database is al de plek voor accounts.

# ADR 0010: Back-ups en bewaking met restic en een dead man's switch

- Status: geaccepteerd (keuze Claude op verzoek van Daniël: "kies zelf de beste optie", 2026-12-06)
- Datum: 2026-12-06

## Context

P0.8 vraagt versleutelde off-site back-ups met hersteltest en schijfbewaking. Het plan liet de keuze
open tussen een Hetzner Storage Box en Backblaze B2. apps01 heeft geen open poorten en de app-container
heeft geen internet.

## Besluit

- **restic op de host**, aangestuurd door servertaken en systemd-timers per stack:
  - `0004-backup.sh` (dagelijks 03:15): `pg_dump` (custom format, gecontroleerd met `pg_restore --list`)
    plus `secrets/`, `.env` en `images.env` in één snapshot met tag `<stack>`. Retentie: 7 dagelijks,
    4 wekelijks, 12 maandelijks.
  - `0005-hersteltest.sh` (wekelijks): de laatste snapshot terugzetten in een wegwerpcontainer met
    hetzelfde PostgreSQL-image, zonder netwerk, en het schema controleren.
  - `0006-gezondheid.sh` (elke 10 min): schijf ≥ 20% vrij, containers gezond, geen mislukte
    `dashboard-*`-units, laatste back-up < 36 uur.
- **Doel: Hetzner Storage Box** (EU, vaste prijs, restic via SFTP met een eigen SSH-sleutel). B2 blijft
  mogelijk: de taken lezen alleen `RESTIC_REPOSITORY` uit `/etc/dashboard/backup.env`.
- **Waarschuwingen via een dead man's switch** (bijv. healthchecks.io): elke taak pingt bij succes
  een URL en bij falen `URL/fail`. Komt een ping niet op tijd, dan alarmeert de dienst ook. Zo
  valt een taak die helemaal niet draait ook op. Daarvoor is geen mailserver op de host nodig.
- Het restic-wachtwoord staat in `/etc/dashboard/restic-password` (0400) én in Daniëls wachtwoordmanager.

## Gevolgen

- De back-up bevat de geheimen van de stack (app_key, DB-wachtwoorden). Daarom is de restic-versleuteling
  en het wachtwoordbeheer kritiek; zie `docs/beveiliging/SLEUTELBELEID.md`.
- Herstel is een gedocumenteerde procedure (`docs/INCIDENT.md`), bewust geen automatische taak.
- Eén extra host-pakket (`restic`, uit de distributie) en een externe pingdienst.

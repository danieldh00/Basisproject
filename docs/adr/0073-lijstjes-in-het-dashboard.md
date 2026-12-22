# ADR 0073: Lijstjes in het dashboard (Postgres als bron, offline schrijfwachtrij)

- Status: geaccepteerd (Daniël 2026-12-21, "lijstjes mag je doen" en "alles akkoord" op de zeven keuzes)
- Datum: 2026-12-21
- Bouwt voort op: ADR 0026 (rollen), 0053 (PWA en push), 0062 (receptenaccount), 0063 (koppeling met de lijstjes-app), 0069 (data per account)
- Wijkt af van: ADR 0053, regel "schrijven staat offline uit en wordt nooit in een wachtrij gezet" (alleen voor dit onderdeel)

## Context

Lijstjes is een Home Assistant-add-on: een offline-eerst PWA voor de to-do-lijsten van HA. Daniël wil die functie in het
dashboard, met alle functies van nu (overdrachtsdossier `docs/OVERDRACHT-DASHBOARD.md` in de Lijstjes-repo, 33 bedrijfsregels,
pariteitschecklist). De add-on blijft draaien tot de omschakeling.

## Besluit

- **Postgres is de bron van waarheid** (migratie 0047, domein `Lists`). HA-lijsten verdwijnen na de omschakeling uit
  HA's eigen dashboard en uit de HA-app; de HA-brug is niet gebouwd. Er is geen automation, script of scène die naar de
  `todo.*`-entiteiten verwijst. Of Assist (spraak) ze gebruikt is niet gecontroleerd: wie dat wil houden zegt het vóór de omschakeling.
- **Parallel eerst.** De add-on en `/api/shopping-list` (ADR 0063) blijven ongemoeid. Het commando `php artisan lists:import <export.json>`
  laadt de export van `export-lijstjes.js` en mag herhaald worden (een lijst wordt teruggevonden op haar HA-entity-id; een bestaande
  lijst wordt alleen met `--replace` vervangen). Omschakelen is een aparte stap na een test in de winkel op twee telefoons.
- **Offline schrijfwachtrij voor lijstjes, idempotent** (afwijking op ADR 0053). Reden: een boodschappenlijst wordt gebruikt waar geen bereik
  is, en dat is het enige dat de app beter doet dan HA's eigen scherm. Wat de afwijking veilig maakt:
  - Het toestel kiest zelf het id van lijst en item (uuid): geen vertaling van tijdelijke ids en geen zoeken op naam na het toevoegen.
  - Elke mutatie heeft een eigen uuid; `list_mutations` onthoudt het antwoord. Een herhaling (antwoord kwam nooit aan) verandert niets.
  - Een mutatie noemt alleen wat hij wijzigt (veldniveau), dus twee telefoons die verschillende velden van één item bewerken overschrijven
    elkaar niet; voor hetzelfde veld wint de laatste. Elk item heeft een `version` voor later.
  - Een mutatie op iets dat weg is, of waar je geen recht op hebt, krijgt `dropped` en verlaat de wachtrij. Er blijft nooit een mutatie eeuwig staan.
  - Wat geen bewerking van een item is (winkels, sjablonen, instellingen, delen, "Naar lijstje") werkt alleen online, zoals in de add-on.
  - De rest van de PWA blijft zonder wachtrij.
- **Rechten per lijst.** Een lijst heeft een eigenaar en wordt per lijst gedeeld (`list_members`). De eigenaar van het dashboard ziet alle lijsten en
  deelt ze; de partner krijgt een lid-account of receptenaccount (onderdeel `lists` staat bij beide aan) en ziet de gedeelde lijsten. Wie een lijst
  mag zien mag er ook alles op doen; verwijderen en delen doet alleen de eigenaar van de lijst (of het dashboard).
- **Gegevens.** Winkel is tekst op het item en op het product: een item houdt zijn label als de winkel verdwijnt. "slager" en "Slager" zijn één winkel
  (unieke index op `lower(name)`). Einddatum is alleen een datum. Standaardwinkels (gevogelte, ander vlees, rest) worden op naam opgezocht in de winkels
  van de lijst en zijn dus per lijst instelbaar door de winkels te beheren. De productcatalogus (naam, aliassen, winkel, koopeenheid) is de
  winkelgeheugen van de add-on, met dezelfde matcher (`ProductMatcher`, op dezelfde testgevallen).
- **"Naar lijstje" in-process.** `POST /api/lists/{list}/ingredients` doet wat de integratie-API van de add-on deed (notatie, ontdubbelen, heropenen,
  winkel) in één transactie op de vergrendelde lijst, dus een dubbele tik voegt niets dubbel toe en er is geen idempotency-header, token of
  wachtrijjob meer nodig. Het antwoord heeft dezelfde vorm als eerder (`added`, `reopened`, `skipped`, `stores`, `matches`).
- **Opruimen.** Afgevinkte items verdwijnen na 24 uur (taak `lists:prune`, samen met mutaties ouder dan 30 dagen). "Legen" blijft bestaan.
- **Push.** Wijzigingen gaan als push naar de eigenaar en de mensen met wie de lijst gedeeld is, nooit naar wie ze maakte, met één bericht per lijst
  (tag `list-<id>` vervangt het vorige: "3 toegevoegd, 1 afgevinkt").
- **Nooit zichtbaar herladen.** Voor het lijstjesscherm geldt de eis van de add-on ook in de dashboard-PWA: een nieuwe versie wordt pas actief
  als de app uit beeld is. Zie het vervolg (scherm) in de tweede PR.

## Gevolgen

- De add-on, de tunnelroute en `/api/shopping-list` kunnen na de omschakeling weg (aparte opruimstap, niet in deze PR).
  Bijgewerkt 2026-12-22: `/api/shopping-list` en de import (ook `lists:import`) zijn verwijderd.
- Een tweede telefoon van dezelfde persoon krijgt geen push van de eigen wijziging (uitsluiten gaat per account, niet per toestel);
  hij ververst bij hervatten.
- Hoeveelheden staan als tekst in de naam ("Gehakt (500 g)"), zoals in de add-on: vrije invoer laat zich niet betrouwbaar parsen.
- De import houdt uit de export alleen vast wat in het dashboard past; push-abonnementen, sessies en tokens gaan niet mee.

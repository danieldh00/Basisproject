# ADR 0079: Apparaten, stroom en weer live uit Home Assistant

- Status: voorgesteld (stap 4 van 6; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0077 (huispagina in Home Assistant), ADR 0078 (huisbestand en 3D-weergave)

## Context

Het 3D-huis moet de apparaten op hun plek tonen met hun echte toestand, de stroom volgen, en verbruik, kosten en weer laten zien. Eerst stond de
lijst met apparaten in een bestand dat de eigenaar uploadde. Zo'n lijst veroudert bij elk nieuw apparaat. De eigenaar wil dat de lijst live uit Home
Assistant komt.

## Besluit

- **Home Assistant is de bron van de lijst.** Zolang de pagina openstaat vraagt `house:listen` elke minuut over de WebSocket-API de ruimtes,
  apparaten, entiteiten en energie-instellingen op. `HouseDiscovery` herkent daarin lampen, stekkers, sensoren, thermostaten en meters. Een token
  zonder beheerdersrechten is genoeg.
- **De gevonden lijst is ook de toegangslijst.** De pagina krijgt alleen waarden van entiteiten uit die lijst. Lukt ophalen niet, dan blijft de
  vorige lijst staan.
- **De rol in de stroom komt uit het Energie-dashboard** van Home Assistant: net, zon, gas, water en gemeten apparaten. Een apparaat dat daar onder een
  ander apparaat valt (`included_in_stat`), telt niet nog eens mee.
- **De kamer komt uit Home Assistant, de precieze plek uit het huisbestand** (`places`). Zonder plek kiest de pagina er zelf een in de kamer en noemt
  die geschat. Een ruimte die het huis niet kent, geeft "Nog te plaatsen": wel in de lijst en in de stroom, niet in het 3D-beeld.
- **Historie uit de eigen statistieken van Home Assistant**, per uur, dag of maand. Vandaag is de statistiek tot het laatste hele uur, plus de
  meterstand van nu min de meterstand van toen. Er zijn dus geen losse dagsensoren nodig.
- **Alleen lezen.** De pagina kan in deze stap niets schakelen.
- **Een niet-bereikbaar apparaat is grijs** en toont nooit de oude waarde als live. Wat niet apart gemeten is, heet "Niet gemeten". Stromen mengen bij
  de meterkast; de pagina wijst geen bron aan voor één apparaat.

## Afgewezen

- **Apparatenbestand uploaden:** dubbel werk en snel verouderd.
- **De app-container laten praten met Home Assistant:** die heeft bewust geen uitgaand netwerk. Vragen gaan via `house_readings`.
- **Een extern weerbericht:** vraagt de locatie te delen; de weerdienst in Home Assistant volstaat.

## Gevolgen

- Migratie 0053: tabel `house_readings` met opgehaalde lijsten en historie.
- Een nieuw apparaat verschijnt binnen een minuut in een open huispagina, een andere naam of ruimte ook.
- Alleen de eerste net-, zon-, gas- en waterbron uit het Energie-dashboard telt mee.
- De neerslagkans ontbreekt als de weerdienst die niet levert; de pagina verzint niets.

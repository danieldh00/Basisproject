# ADR 0100: Het huis opent sneller

Status: aanvaard, 2026-12-24. Vult ADR 0084 en ADR 0097 aan.

## Aanleiding

De eigenaar vindt het huis soepel zodra het er staat, maar het openen duurt lang. Er waren drie oorzaken:

- De naam waaronder het berekende licht bewaard werd, bevatte de bestandsnaam van de code. Na elke nieuwe versie van de pagina
  rekende het apparaat het licht opnieuw uit. De getekende materialen (ruim 50, zo'n 6 seconden rekenwerk) werden bij elk
  bezoek opnieuw gemaakt.
- Het eerste beeld wachtte op alle materialen, ook die van binnen, en daarna pas werden licht en programma's gemaakt.
- De pagina vroeg eerst wie er is ingelogd, daarna het huisbestand en daarna pas de code die het huis tekent.

## Besluit

- Getekende materialen blijven in IndexedDB op het apparaat (`paint-*`), compact opgeslagen. De sleutel bevat de naam van het
  workerbestand, en die verandert alleen als het tekenen zelf verandert.
- Het licht wordt bewaard onder een vingerafdruk van de vormen waarop het valt. Verandert de manier van rekenen, dan gaat
  `WAY` in `scene/bake.ts` omhoog.
- Het eerste beeld wacht alleen op materialen die buiten te zien zijn. Elk materiaal heeft vanaf het begin een plaatje van
  een pixel, zodat zijn programma hetzelfde blijft. Tekenen, licht en programma's lopen daardoor tegelijk.
- Huisbestand, apparatenlijst, kamerlijst en de code van het huis worden tegelijk met de aanmelding opgevraagd (`ahead.ts`).
  De server beslist per vraag of er antwoord komt; er is geen recht bijgekomen.

## Overwogen

- Materialen als bestanden op de server zetten: de kleuren komen uit het huisbestand, dus dan moet de server ze tekenen, en
  het zijn tientallen megabytes per apparaat.
- Het hele huis op de server laten tekenen: dat is al afgewezen in ADR 0099.

## Gevolgen

- Gemeten in de testomgeving, zonder grafische kaart: opnieuw openen van 5,6 naar 3,8 s, openen na een nieuwe versie van 10,4
  naar 3,8 s. De allereerste keer op een apparaat van 10,4 naar 9,2 s, daar telt vooral het licht.
- Het huis gebruikt ongeveer 70 MB meer opslag op het apparaat. Bij uitloggen verdwijnt die.
- Niet getest op een echte iPhone of iPad.

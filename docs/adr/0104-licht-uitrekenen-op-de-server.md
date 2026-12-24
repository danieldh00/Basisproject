# ADR 0104: De server rekent het licht van een kamer uit

Status: aanvaard, 2026-12-24.

## Aanleiding

Het licht van een fotorealistische kamer (ADR 0092) kost bij elk ander meubel ongeveer een uur rekenen. Tot nu toe deed
Claude dat en wachtte erop. De eigenaar wil een nieuw meubel meteen zien, met benaderd licht, en het precieze licht op de
eigen server laten uitrekenen, zonder dat Claude daarop wacht. Op die server draait ook ander werk, dus er moet een grens
op de processor zitten en de voortgang moet te zien zijn.

## Besluit

- Claude plaatst de kamer eerst met snel, benaderd licht (ADR 0093). Daarna stuurt Claude een pakket voor het precieze
  licht, met een eigen uploadcode (`prepare-house-light-upload`), en is klaar.
- Een aparte container `light` met Blender rekent. Hij deelt één map met de app en de scheduler en heeft verder niets:
  geen netwerk, geen geheimen, geen database, alleen-lezen bestandssysteem, geen root.
- Het pakket bevat alleen gegevens: de scène, een lijst met stappen en de kamer zelf. De container voert niets uit wat in
  een pakket staat. De code in deze repo kent geen enkele kamer; alles over het huis zit in het pakket.
- Hooguit 75% van de processors, laagste voorrang, hooguit 3 GB geheugen. Elke stap is een eigen proces en blijft bewaard,
  dus na een herstart gaat het verder waar het was.
- De scheduler plaatst het resultaat, en alleen als de kamer nog dezelfde is als waarvoor gerekend is. Een nieuwer pakket
  voor dezelfde kamer vervangt het oude.
- Het image heeft de versie van het pakketformaat als tag (`light-1`) en staat bij het app-image. Een release van de app
  onderbreekt het rekenen dus niet. Servertaak 0002 houdt de container bij, los van de update: gaat hij stuk, dan werkt
  het dashboard gewoon door.
- De pagina toont de voortgang als één dichtgevouwen regel onder de titel.

## Overwogen

- Rekenen in de wachtrij van de app: dan zit Blender in elk app-image en deelt het rekenen geheugen en rechten met de app.
- De generator van Claude op de server draaien: dan voert de server code uit een upload uit, of staat het huis in de repo.
- Alleen 's nachts rekenen: niet nodig, want ander werk gaat altijd voor.
- Een videokaart: sneller, maar de server heeft er geen en de rekentijd is niet belangrijk.

## Gevolgen

- Nieuwe afhankelijkheden, alleen in dit image: `bpy` (Blender) voor het licht en `oidn` voor het wegwerken van ruis. Er is
  geen lichter alternatief dat hetzelfde beeld geeft. Het image is ongeveer 2 GB.
- De wijziging in `ops/` vraagt eenmalig servertaak 0003.
- Tot het licht klaar is, ziet de kamer er iets minder echt uit. De pagina zegt dat.
- Alleen kamers met een pakket krijgen precies licht; het pakket maken blijft werk van Claude.

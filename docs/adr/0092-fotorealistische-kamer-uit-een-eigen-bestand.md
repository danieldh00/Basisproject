# ADR 0092: Een fotorealistische kamer komt uit een eigen, privé kamerbestand

Status: aanvaard, 2026-12-23

## Aanleiding

`/huis` bouwt het hele huis in code uit het huisbestand. Dat is klein en snel te wijzigen, maar het licht in een kamer
blijft een benadering: geen weerkaatsing tussen muren, en meubels zijn eenvoudige vormen. Een browser op een telefoon kan
echt licht niet zelf uitrekenen. De eigenaar koos na een proef voor één kamer met vooraf berekend licht.

## Besluit

- Een kamer kan naast het huisbestand een kamerbestand hebben: vormen, materialen en foto's van het licht, buiten het
  dashboard berekend. Per lamp, voor de hemel en per zonnestand is er één foto. De pagina telt ze op naar de lampen,
  dimstand, gordijnen, zon en bewolking van dat moment. Er hoeft dus niets opnieuw berekend te worden als een lamp aangaat.
- Het huisbestand blijft bepalen wat het huis is. Namen, aantikken en panelen blijven van het huis. De kamer vervangt
  alleen het beeld binnen zijn eigen ruimte (`scene/taken.ts`), en alleen als die verdieping open is.
- Het bestand is privé, net als het huisbestand: in de database, alleen voor de eigenaar, wijzigen na
  wachtwoordbevestiging. In de repository staat alleen de code en een verzonnen kamer in de tests.
- Het gaat in drie delen heen en weer (gedeeld, telefoon, groot scherm), elk hoogstens 7 MB. Zo past het binnen de
  bestaande uploadgrens en haalt een telefoon alleen zijn eigen, kleinere deel op. De naam van een versie is de SHA-256 van
  het hele bestand; de pagina toont een versie pas als alle drie de delen er zijn.
- Eigen inpakformaat met gzip van de browser (`DecompressionStream`). Zo is er geen nieuwe dependency en geen WebAssembly
  nodig, en blijft de CSP van `/huis` (`script-src 'self'`) gelijk.
- Gaat er iets mis (geen bestand, oude browser, te weinig geheugen, tekenen zonder grafische kaart), dan blijft de kamer
  zoals hij was.

## Overwogen

- Alles live laten uitrekenen (path tracing in de browser): te traag en te warm op een telefoon.
- glTF met meshopt en KTX2: de gangbare keuze, maar vraagt WebAssembly en dus een ruimere CSP.
- De bestanden als statische webbestanden: dan staan maten en inrichting van het huis openbaar.

## Gevolgen

- Een ander meubel of een andere kleur in die kamer vraagt een nieuw kamerbestand. Verandert alleen het huisbestand, dan
  loopt de kamer achter.
- De eerste keer openen haalt een paar MB extra op; daarna staat het op het apparaat, tot uitloggen.
- Meer kamers tegelijk kan nog niet. Dat vraagt een tabel per kamer en laden per verdieping (gedaan in ADR 0095).

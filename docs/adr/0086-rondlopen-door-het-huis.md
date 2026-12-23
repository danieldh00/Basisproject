# ADR 0086: Rondlopen door het huis op ooghoogte

- Status: vervallen (2026-12-23): de eigenaar vindt rondlopen niet nodig, de code is verwijderd
- Datum: 2026-12-23
- Bouwt voort op: ADR 0078, ADR 0081 en ADR 0085

## Context

Het huis was alleen van bovenaf te bekijken. De eigenaar wil er zelf doorheen lopen en onderweg de lampen bedienen. Het huisbestand kent muren,
deuren, trappen en spullen, maar geen plafonds, en er staat niet in welke kant een deur opengaat.

## Besluit

- **Door eigen ogen, geen poppetje.** In kleine kamers zit een camera achter iemands rug meteen in de muur.
- **Botsen met wat er getekend is.** `model/walk.ts` leidt uit het huisbestand af waar je kunt staan: muren, hekken, meubels en apparaten zijn
  gedraaide rechthoeken, een trap is een vloer die oploopt. Een eigen berekening van zo'n 250 regels in het platte vlak is genoeg.
- **Plafonds alleen tijdens het lopen.** Ze worden uit de plafondhoogte, de spotjes en de dakvorm afgeleid en zijn van bovenaf onzichtbaar.
- **Deuren draaien zelf open** als je ernaartoe loopt en vallen achter je dicht. De draairichting is afgeleid: naar de kamer met de minste
  deuren. `handle` in het huisbestand bepaalt de kant van de scharnieren.
- **Aantikken schakelt meteen**, zonder eerst een paneel te openen: je staat er immers voor. De regels van ADR 0081 blijven gelden: wat
  bevestiging vraagt opent zijn paneel, wat niet geschakeld mag worden toont alleen zijn stand. Bereik: 3,5 m, en er mag geen muur of dichte
  deur tussen staan. Een spotje in het plafond staat voor de schakelaar waar het op reageert.

## Afgewezen

- **Een physics-engine (Rapier, cannon-es):** een extra dependency van honderden kB voor rechthoeken in het platte vlak.
- **`PointerLockControls`:** verbergt de muis, waardoor je geen lamp kunt aanklikken, en werkt niet in elk iframe en niet op een telefoon.
- **Zwaartekracht, springen en bukken:** voegt niets toe aan het bekijken van een huis.

## Gevolgen

- Geen migratie, geen nieuwe dependency, geen wijziging van het huisbestand nodig.
- Bovenlangs verandert er niets: plafonds zijn dan onzichtbaar en deuren zijn dicht.
- Een kast van minder dan ongeveer 0,6 m diep kun je niet in.
- Snelheid op een echte telefoon is nog niet gemeten.

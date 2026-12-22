# ADR 0083: Buurhuizen blijven staan en spullen horen bij een muur

- Status: voorgesteld (stap 7; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0078 en ADR 0082

## Context

Alles rond het huis dat in de weg stond, verdween. Dat was vaak een aangebouwd huis ernaast, en dan lag daar een leeg grasveld.
Verder gaf een scan van de begane grond details die het huisbestand nog niet kon beschrijven: bovenkasten, planken, wandlampen en gekleurde muren.

## Besluit

- **Een huis verdwijnt nooit.** Staat het in de weg, dan wordt het laag afgesneden en ligt er een dichte vloer in, zoals een doorsnede
  op een bouwtekening. Is een verdieping open, dan zijn de aangebouwde huizen op dezelfde hoogte afgesneden als het eigen huis. Van buiten blijven
  aangebouwde huizen heel, behalve als de kijker erin staat.
- **Alleen bomen vervagen**, ook smalle bomen die maar een deel van het huis bedekken.
- **`hangs: true` koppelt een voorwerp aan de dichtstbijzijnde muur** van zijn verdieping. Zakt die muur, dan zakt het voorwerp mee.
- **Dakkapellen bij buren** staan als `dormers` in het huisbestand, met kant, plek en hoogte.
- **De bron blijft privé.** Scan, luchtfoto en maten staan alleen in het versleutelde huisbestand of buiten de repo.

## Afgewezen

- **Buurhuizen doorzichtig maken:** dan lopen lijnen en vlakken van twee huizen door elkaar, en het kost meer rekenwerk op de telefoon.
- **De scan zelf tonen:** zwaar, rommelig en niet te openen per verdieping.

## Gevolgen

- Geen migratie en geen nieuwe dependency. Een huisbestand met de nieuwe velden werkt pas na deze release.

# ADR 0084: Het huis onthouden op het apparaat, en een doorsnede

- Status: voorgesteld (stap 8; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0078, ADR 0082 en ADR 0083

## Context

Op de telefoon stotterde `/huis` in het iframe en bij elk openen stond er eerst een tijd "Huis bouwen". Elk beeld werd helemaal opnieuw getekend,
ook als alleen een stroomlijn liep. Verder oogde de omgeving kaal en nep, en waren de verdiepingen alleen een voor een te zien.

## Besluit

- **Het laatste beeld en het uitgerekende licht blijven op het apparaat** (IndexedDB `house`). Bij het openen staat dat beeld er meteen; het
  echte huis neemt het over zodra het klaar is. Het licht geldt alleen voor precies hetzelfde huisbestand (SHA-256).
- **Het beeld is privé.** Het hoort bij één gebruiker, wordt pas getoond na inloggen, en uitloggen wist alles. Er staan geen waarden, namen of
  stroom in, alleen het huis van buiten.
- **Staat de camera stil, dan tekent een telefoon het huis één keer** en daarna alleen nog wat beweegt (`scene/still.ts`): stroomlijnen,
  regen en de puls bij beweging. Tijdens het draaien past de resolutie zich aan, en `backdrop-filter` boven het bewegende beeld is weg.
- **Doorsnede:** een snijvlak in de shader haalt één zijkant van het huis weg, zodat alle verdiepingen tegelijk open zijn. Geen tweede model.
- **Spotjes zijn alleen licht.** Er is geen plafond in beeld, dus een lamp zou zweven. De dimstand bepaalt hoe fel de plek is.
- **Planten zijn kaartjes met een getekend blad** (`scene/foliage.ts`), in code gemaakt en met het seizoen mee: kaal van november tot en met maart.

## Afgewezen

- **De luchtfoto op de grond leggen:** onscherp van dichtbij, met schaduwen van een ander uur.
- **Een service worker voor `/huis`:** bestanden staan al in de cache van de browser; het bouwen kostte de tijd, niet het ophalen.
- **Het hele gebouwde huis opslaan:** tientallen megabytes, en het laden daarvan is niet duidelijk sneller dan bouwen.

## Gevolgen

- Geen migratie en geen nieuwe dependency. Een huisbestand met `keep` bij een boom of met de hogere aantallen werkt pas na deze release.
- Wist de browser de opslag, dan bouwt het huis zich gewoon opnieuw op.

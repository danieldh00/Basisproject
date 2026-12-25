# ADR 0105: De app gebruikt op een tablet het hele scherm

Status: aanvaard, 2026-12-25.

## Aanleiding

`/pwa` was een telefoonscherm: op een iPad van 12,9 inch stond alles in een kolom van 640 px met een zwevende balk
onderaan. De eigenaar wil de recepten en de rest van de app ook op die iPad gebruiken, staand en liggend.

## Besluit

- Eén app, twee indelingen, gekozen op de maat van het venster en niet op het soort apparaat: tablet vanaf 744 px breed en
  600 px hoog. De hoogte houdt een gekantelde telefoon erbuiten. Naast een andere app (Split View) krijgt een smal venster
  vanzelf de telefoonindeling. De twee grenzen staan in `frontend/src/pwa/tablet.ts` en dezelfde in de CSS.
- De tabbalk is op een tablet een vast menu links, met dezelfde knoppen in dezelfde volgorde.
- Vanaf 1000 px breed staat bij een geopende taak, wijn of lijstje de lijst ernaast (`MasterPane.vue`), zoals op de pc. Het
  is hetzelfde scherm als op de telefoon. Een volgend item neemt de plek van het vorige in, dus Terug verlaat het item.
- Recept en kookmodus staan in twee kolommen, het takenbord toont alle statussen. Een scherm dat de breedte gebruikt heeft
  de klasse `wide`; formulieren en gesprekken blijven een leesbare kolom.
- Een iPad meldt zich als Mac. `isIos()` herkent hem aan het aanraakscherm, voor de uitleg over installeren en push.

## Overwogen

- Zwevend menu onderin houden en alleen verbreden: minder werk, maar geen lijst naast de inhoud.
- De desktopversie op de iPad gebruiken: die heeft geen recepten, wijn, offline kopie en push.

## Gevolgen

- Een breed browservenster op een pc krijgt op `/pwa` ook de tabletindeling.
- Een nieuw scherm in `/pwa` werkt zonder extra werk in een kolom; `wide` en een plek in `lists` (`PwaApp.vue`) zijn een keuze.
- `e2e/tablet.spec.ts` controleert elk scherm op 1024 × 1366 en 1366 × 1024, met layout en axe.

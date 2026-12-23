# ADR 0099: Een tik reageert direct, en de avond is rustig verlicht

Status: aanvaard, 2026-12-23. Vult ADR 0096, 0097 en 0098 aan.

## Aanleiding

De eigenaar bekeek de huispagina op zijn telefoon en zag:

- Na een tik op een verdieping gebeurde er zo'n 5 seconden niets: de pagina wachtte stil op de fotorealistische kamers.
- Buiten sprong de verlichting ineens aan, en die was veel te fel. Gesloten jaloezieën waren niet te zien.
- De doorsnede had kartelige randen, te blauwe stenen, vlekken op de natte grond en een egaal geel raam.

## Besluit

- De camera vliegt direct bij een tik (`Viewer.approach`). Het huis gaat open zodra de kamers klaar zijn. Duurt dat langer
  dan 0,7 seconde, dan staat er "Kamers laden…".
- Na de kamers van de open verdieping worden ook de bestanden van de andere verdiepingen vast opgehaald. Texturen gaan een
  voor een naar de grafische kaart, en alles wordt een keer onzichtbaar getekend (`Finish.rehearse`), zodat het werk niet
  tijdens de vlucht valt.
- Bij een gesloten huis in het donker is achter het glas de echte, verlichte kamer te zien (`scene/lit.ts`) in plaats van een
  geel vlak. Gesloten jaloezieën laten alleen een dun randje licht door. De verlichting komt geleidelijk terug als het huis
  sluit.
- Lampen binnen verlichten de buitenkant niet meer, en andersom.
- In de doorsnede is een kamer zonder brandende lamp 's avonds donker, want de plafonds zijn er dan nog.
- Een stilstaand beeld is het gemiddelde van drie tekeningen die een deel van een pixel verschillen, en daarna worden de
  randen verzacht (FXAA). Tijdens het bewegen daalt alleen de resolutie als het apparaat het niet bijhoudt; een stilstaand
  beeld is altijd scherp.

## Overwogen

- De verdieping direct openen met de eenvoudige kamers en die later vervangen: dat gaf eerder juist de klacht dat eerst de oude
  kamer verschijnt.
- De kamers op de server laten tekenen: het licht volgt de lampen, de zon en de camera, dus elk beeld zou opnieuw over het
  netwerk moeten.

## Gevolgen

- Er wordt na het openen meer op de achtergrond opgehaald. De bestanden blijven op het apparaat bewaard, dus dat gebeurt per
  versie een keer.
- Niet getest op een echte iPhone of iPad.

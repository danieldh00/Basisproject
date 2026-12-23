# ADR 0097: Een vast aantal lampen, en materialen tekenen op de achtergrond

Status: aanvaard, 2026-12-23.

## Aanleiding

De huispagina stond op een telefoon seconden stil als de eigenaar Doorsnede koos, en het openen duurde lang. Gemeten:

- Three.js bouwt elk belicht materiaal opnieuw zodra het aantal zichtbare lampen verandert, of een materiaal ook van
  achteren zichtbaar wordt. Doorsnede deed allebei: 14 programma's opnieuw.
- Bij het openen ging de meeste tijd naar het tekenen van de materialen (48 oppervlakken) op de pagina zelf.
- Het laatste beeld, dat meteen bij het openen hoort te staan, was een `blob:`-adres. De CSP staat dat niet toe, dus in
  productie was het nooit te zien.

## Besluit

- Er staan altijd vier lampen in het beeld (`MAX_LIGHTS` in `scene/devices.ts`). De sterkste zichtbare lampen krijgen ze;
  een lamp die over is geeft geen licht.
- Massieve materialen zijn altijd tweezijdig. De shader laat de achterkant weg zolang het huis niet is doorgesneden.
- Materialen worden getekend door hoogstens vier workers (`scene/dressing.ts`, `scene/painter.worker.ts`). Zonder workers,
  of als er een uitvalt, tekent de pagina de rest zelf.
- Het laatste beeld is een `data:`-adres.

## Overwogen

- Het huis op de server tekenen en als beeld sturen: draaien en inzoomen vraagt dan om een nieuw beeld per beweging, en de
  server heeft geen grafische kaart. De kamers en hun licht zijn al vooraf berekend.
- De getekende materialen op de server bewaren: ongeveer 100 MB ongecomprimeerd, meer dan het tekenen kost.

## Gevolgen

- In de testomgeving (zonder grafische kaart) kost het tekenen van de materialen ongeveer 2 in plaats van 5 tot 8 seconden, en bouwt
  Doorsnede 1 in plaats van 14 programma's; de tweede keer geen. Het beeld is gelijk gebleven.
- De eerste keer Stroom bouwt nog wel een paar programma's.
- Niet getest op een echte iPhone.

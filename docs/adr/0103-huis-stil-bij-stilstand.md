# ADR 0103: Het 3D-huis tekent niets als niemand het gebruikt

Status: aanvaard, 2026-12-24.

## Aanleiding

Een laptop met een losse videokaart ging hard blazen als `/huis` openstond, en op een telefoon kost het batterij. Gemeten
in het voorbeeldhuis, zonder aanraking: 965 getekende beelden in 30 seconden. Op de laptop was elk daarvan een volledige
tekening van het huis, omdat er bijna altijd wind staat en de bladeren dan bewegen. Op een telefoon kwamen de lopende
stroomlichtjes over het bewaarde beeld. Ook tekende elke nieuwe reeks waarden (elke 2 seconden) het hele huis opnieuw.

## Besluit

- Bladeren, regen, stroomlichtjes en de kring bij beweging lopen door tot 6 seconden na de laatste aanraking
  (`REST_MS` in `scene/rest.ts`). Daarna staat het beeld stil, op volle kwaliteit, en vraagt de pagina geen beelden meer aan.
- Een vinger, muisknop, scrollwiel of toets ergens op de pagina zet alles weer aan, in het eerstvolgende beeld.
- Nieuwe waarden tekenen alleen als er iets te zien is (`seen()`): een lamp, gordijnen, een waarschuwing of ander weer.
  Een andere stroomsterkte tekent alleen de lichtjes over het bewaarde beeld. Teksten op labels zijn gewone HTML.
- De zon schuift per minuut in één beeld op in plaats van in een reeks; ander weer komt bij stilstand ook in één beeld.

## Overwogen

- Minder beelden per seconde bij stilstand: blijft warmte kosten voor beweging waar niemand naar kijkt.
- Alleen de bladeren stilzetten: de lichtjes houden de videokaart dan nog steeds wakker.

## Gevolgen

- Een scherm dat openstaat zonder aanraking toont stilstaande regen en stroomlichtjes. De richting van een stroom staat in
  het paneel.
- Gemeten na de wijziging, dezelfde 30 seconden: 8 beelden.
- Iets nieuws dat vanzelf beweegt hoort in `HouseScene.alive()`; een nieuwe live waarde die te zien is hoort in `seen()`,
  anders verschijnt ze pas bij de volgende aanraking.

# ADR 0085: Het huis filmisch, met een nabewerking in eigen beheer

- Status: geaccepteerd
- Datum: 2026-12-23
- Bouwt voort op: ADR 0083 en ADR 0084

## Context

Het huis klopte, maar oogde als een tekening: vlak licht, scherpe randen overal en een omgeving die even hard de aandacht trok als de kamer. De
inhoud van het huis (indeling, meubels, kleuren) mocht niet veranderen, alleen hoe het in beeld komt.

## Besluit

- **Eigen nabewerking in `scene/finish.ts`** (vervangt `still.ts`): schaduw in hoeken, gloed rond lampen, een onscherpe en donkerder omgeving
  rond een open verdieping, en een kleurzweem per moment van de dag. Alles in enkele passen op de bestaande renderer; geen nieuwe dependency.
  Een apparaat zonder grafische kaart slaat de nabewerking over.
- **Buurhuizen zijn altijd heel.** Staat er een in de weg, dan komt de camera erboven (`rise()`), in plaats van dat het huis laag wordt
  afgesneden (dit vervangt dat deel van ADR 0083). De aangebouwde buren worden bij een open verdieping nog wel op vloerhoogte afgesneden, en
  zijn in de doorsnede weg aan de open kant.
- **Vier seizoenen voor planten** (`seasonOf`): in de herfst valt er blad, dat blijft bruin liggen tot het voorjaar.
- **Jaloezieën en gordijnen volgen de zon**, ook met de tijdschuif. Staat er een tijd in het huisbestand (`curtains.workdays`), dan gaan ze op maandag tot en met vrijdag op die tijd open, ook als het nog donker is. Alleen in beeld: het is geen apparaat en er staat geen toestand bij.
- **Wat op iets staat dat aan een muur hangt, zakt mee met die muur.**
- **Auto's volgen wie er thuis is** (`outside.cars` in het huisbestand). In code getekend, zonder merkteken of kenteken.
- **Het dagboek (ADR 0082) bewaart ook wie er thuis was**, op verzoek van de eigenaar: per persoon alleen thuis of niet thuis, nooit waar iemand
  anders was. Versleuteld, net als de rest. Dagen die al bewaard waren, worden één keer opnieuw gelezen zolang Home Assistant ze nog weet (9 dagen).
  Van een moment zonder opname en in de toekomst staat er geen auto.

## Afgewezen

- **`EffectComposer` van Three.js:** meer passen dan nodig, en de bewaarde stilstaande tekening past er niet in.
- **Losse 3D-modellen voor meubels:** groot om te laden, en ze kloppen niet met het echte huis.

## Gevolgen

- Geen migratie en geen nieuwe dependency. Een huisbestand met `clinkers`, `iron`, `radiator`, `tube`, `pillow`, `duvet`, `curtain`, `paths`,
  `litter`, `bloom` of `cars` pas zetten als deze versie draait: een oudere pagina keurt het af.
- Bij de buren brandt nooit licht: dat weten we niet, en het leidt af. De gordijnen achter hun ramen zijn verzonnen.
- Snelheid op een echte telefoon is nog niet gemeten.

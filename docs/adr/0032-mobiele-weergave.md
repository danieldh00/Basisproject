# ADR 0032: Mobiele weergave

- Status: geaccepteerd (wens Daniël 2026-12-08 "mobiele weergave"; Daniël was weg en liet de keuzes aan Claude)
- Datum: 2026-12-09
- Bouwt op: ontwerp C "Bord per status" (layout-shell), ADR 0025 (Instellingen), de vaste opbouw lijst + zijpaneel

## Context

Op een telefoon (375 px) werkte alles, maar prettig was het niet:

- het hoofdmenu nam drie regels knoppen in beslag, nog vóór de zoekbalk en de inhoud;
- een geopend zijpaneel kwam bóven de lijst te staan, met de hele lijst eronder, zodat je na opslaan of sluiten moest
  zoeken waar je was;
- het bord per status scrolde zijwaarts, met kolommen die half in beeld stonden.

Daniël wil overal dezelfde opbouw (uniformiteit). De mobiele weergave is dus geen apart ontwerp, maar dezelfde schermen
die zich aanpassen.

## Besluit

- **Hoofdmenu ingeklapt onder 720 px**: één regel met de naam en een knop "Menu: <huidig scherm>" (`aria-expanded`),
  daaronder de zoekbalk. Het menu klapt open als lijst over de volle breedte en sluit vanzelf na een keuze.
- **Zijpaneel als volledig scherm onder 1024 px**: zolang een paneel open is, verdwijnen de lijst (`.list-area` /
  `.board-area`) en de acties van de pagina; de paginatitel blijft staan ter oriëntatie. Sluiten (kruisje of de
  terugknop van de browser) brengt de lijst terug op de plek waar je het item aantikte. Dit is één regel in `main.css`
  voor alle schermen met de vaste opbouw `.head` + `.layout.with-panel`; een nieuw scherm met die opbouw krijgt het vanzelf.
- **Scrollen** (`router/scroll.ts`, een `afterEach`-hook; `scrollBehavior` is verouderd in deze router-versie): op een
  smal scherm opent een paneel bovenaan en keert sluiten terug naar de bewaarde positie in de lijst; andere schermen
  beginnen bovenaan. Op een breed scherm verandert niets (het paneel staat sticky naast de lijst).
- **Bord: één kolom tegelijk onder 720 px**, gekozen met een rij statusknoppen (`aria-pressed`, met aantallen) in plaats
  van zijwaarts scrollen. Het bord begint op "Actief"; een geselecteerd project haalt zijn kolom naar voren. Geen
  tab-rol: op een breed scherm zijn de knoppen weg en zijn de kolommen gewone secties.
- Breekpunten blijven zoals ze waren: 720 px (telefoon) en 1024 px (paneel naast de lijst).

## Gevolgen

- E2e-tests die op beide breedtes lopen, gebruiken `e2e/support/phone.ts` (`mainMenu`, `showColumn`, `showList`);
  `e2e/mobile.spec.ts` test het ingeklapte menu, het paneel als volledig scherm en de kolomkeuze op 375 px.
- Het takenbord per project (ADR 0031) volgt hetzelfde patroon voor de statuskolommen.
- `:has()` in CSS is nodig (alle actuele browsers). Een oudere browser toont de pagina-acties ook bij een open paneel.

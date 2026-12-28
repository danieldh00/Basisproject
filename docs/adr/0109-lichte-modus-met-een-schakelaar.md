# ADR 0109: lichte modus met een schakelaar, en één schaal voor tekst

Status: aanvaard, 2026-12-28. Vervangt "alleen donker, geen schakelaar" uit ADR 0107.

## Aanleiding

De eigenaar wil kunnen wisselen naar een lichte modus. Bij het verfijnen van alle schermen bleken er ook ongeveer dertig losse
lettergroottes in de componenten te staan.

## Besluit

- Donker blijft de standaard. De schakelaar staat in het menu van het dashboard, en in de app onder Meer en in het menu bij de
  initialen. De keuze geldt per apparaat (`localStorage`) en voor dashboard en app samen, want die delen dezelfde opslag.
- De lichte kleuren zijn dezelfde variabelen in `tokens.css`, onder `:root[data-theme='light']`. Componenten weten niet welke
  modus aan staat.
- Oranje vulling is in beide modi gelijk (`--color-fill`, `--color-lit`), met donkere tekst. Oranje als tekst of lijn
  (`--color-accent`) is in de lichte modus donkerder, anders is het contrast te laag.
- `public/theme.js` zet de modus vóór het eerste beeld. Een los bestand, want de CSP staat geen script in de pagina toe.
- Lettergroottes komen uit één schaal van tien stappen (`scale.css`). Aankruisvakjes, keuzerondjes, keuzelijsten en
  bestandsknoppen worden op één plek getekend (`controls.css`).
- De browsertest controleert het contrast van elk scherm in beide modi.

## Overwogen

- Het apparaat volgen (`prefers-color-scheme`): dan verandert het dashboard vanzelf voor wie zijn telefoon licht heeft staan. De
  eigenaar koos bewust donker en vroeg om een schakelaar.
- De keuze bij het account bewaren: vraagt een kolom, een route en een flits bij het openen, voor een voorkeur die per scherm
  mag verschillen.

## Gevolgen

- Een nieuwe kleur moet in beide modi worden gezet.
- De opstartbeelden van de app op iPhone en iPad blijven donker; iOS kiest ze voordat de app draait.
- `/huis` en de mails veranderen niet.

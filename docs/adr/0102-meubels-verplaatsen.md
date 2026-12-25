# ADR 0102: Meubels verplaatsen in een kamer met voorberekend licht

Status: aanvaard, 2026-12-24.

## Aanleiding

De eigenaar wil op de huispagina meubels verplaatsen en wisselen, en andere opstellingen voorgesteld krijgen. In een
fotorealistische kamer (ADR 0092) is het licht vooraf berekend: een verschoven bank laat zijn oude schaduw op de vloer
achter, en de kamer opnieuw berekenen duurt ruim een half uur.

## Besluit

- Het kamerbestand krijgt per meubel een eigen groep en een beschrijving (`pieces`): plek, maat, soort en waarmee het te
  wisselen is. Het manifest blijft versie 1; een kamerbestand zonder `pieces` werkt als voorheen.
- Zolang alles op zijn plek staat, verandert er niets aan het beeld. Zodra iets verschuift, wisselt de kamer naar licht
  dat is berekend zonder losse meubels (`free`), met elk meubel los in die kamer. Elk meubel neemt zijn eigen schaduw op
  de vloer mee (`shades`, `scene/shades.ts`). De zon en haar schaduw worden al live getekend. Het teruggekaatste zonlicht
  is niet per opstelling berekend en volgt de verhouding van het hemellicht.
- Verplaatsen gebeurt op de grafische kaart, per groep (`uMove`). De vormen blijven zoals ze zijn.
- De plek van een meubel staat bij de indeling van apparaten (`house_placings`, item `piece-<id>`), dus op elk scherm
  gelijk en zonder migratie. "Zoals nu" zet de echte opstelling terug en bewaart dat (aangepast
  2026-12-25: eerst was het alleen kijken, en stond de proef er na opnieuw openen weer). "Proef" haalt de proef terug
  zolang de pagina open is.
- Voorstellen rekent de pagina zelf uit, in een worker (`model/furnish.ts`): plekken proberen, weglaten wat niet past of de
  looproute dichtzet, en per idee de beste bewaren. Elk voorstel noemt ook de nadelen.
- Blijft een opstelling, dan leest Claude haar over MCP (`get-house-file` met pad `layout`) en berekent het licht precies.

## Overwogen

- Al het licht live tekenen: te zwaar voor een telefoon en zichtbaar minder echt.
- Elke opstelling vooraf berekenen: ruim een half uur en enkele megabytes per opstelling, en zelf schuiven kan dan niet.
- Voorstellen door een taalmodel: kost per keer geld en weet niet of iets past. Meten en rekenen kan de pagina zelf.

## Gevolgen

- Licht en schaduw van een verschoven opstelling zijn een benadering. De schaduw van een meubel op een muur of op een
  ander meubel ontbreekt. De pagina zegt dat erbij.
- Het kamerbestand wordt groter door de extra lichtbeelden. Die worden pas uitgepakt als er iets verschuift.
- Zonder fotorealistische kamer (software-weergave, of geen kamerbestand) is er geen tabblad Meubels.

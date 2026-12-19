# ADR 0054: Receptentracker

- Status: geaccepteerd (Daniël 2026-12-19: "doe maar wat je aanbeveelt", mix van ontwerp A en C)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0019 (MCP), 0026 (rollen), 0053 (PWA)

## Context

Daniël wil recepten bewaren per kookapparaat (kamado, Instant Pot Pro, Le Creuset, RVS pan) en sauzen. Claude schiet
ze in via MCP; op de telefoon moet je er visueel mee kunnen koken. Daarbij: een RVS-pan-recept kent een warmtebron (bij
hem een keramische kookplaat, stand 1 tot 9), de hoeveelheid vlees moet aan te passen zijn met meeschalende
ingrediënten, en tijdens het koken moet je de volgende stap alvast zien om je voor te bereiden.

## Besluit

- **Domein `Recipe`** met drie tabellen (migratie 0033): `recipes` (apparaat, titel, warmtebron, `scale_by` en
  `scale_amount`, totale tijd, temperatuur), `recipe_ingredients` en `recipe_steps`. Apparaat is een enum
  (`kamado`, `instant_pot_pro`, `le_creuset`, `stainless_pan`, `sauce`); sauzen zijn een eigen groep. Hoeveelheden zijn
  `decimal` (geen geld).
- **Schalen op één getal.** Het recept is geschreven voor `scale_amount`: porties, of gram van het hoofdingrediënt
  (`scale_by = weight`, bijvoorbeeld varkensschouder). De app rekent alle ingrediënten lineair om. Regels met
  `scales = false` (houtskool, een scheut azijn) en regels zonder hoeveelheid ("naar smaak") blijven staan. Een tijd die
  meegroeit (`timer_scales`) groeit met de wortel van de factor: een groter stuk vlees heeft langer nodig, maar niet
  evenredig. Dat is een vuistregel en staat zo in het scherm.
- **Schrijven alleen via MCP** (`create-recipe`, `update-recipe`, alleen eigenaar), lezen via `list-recipes` en
  `get-recipe`. Een lijst (ingrediënten of stappen) in `update-recipe` vervangt de hele lijst. De app leest via
  `GET /api/recipes`, `GET /api/recipes/{id}` en archiveert met `POST /api/recipes/{id}/archive`. Er is geen hard delete
  via de API. Leden en bouwers hebben er niets mee: de routes staan niet in `RestrictMembers::ALLOWED`.
- **Warmtebron:** `ceramic`, `induction`, `gas`, `electric`, `oven`. Een stap heeft `heat_level` 1 tot 9 of
  `temperature_c`. Alleen bij keramisch toont de app "stand 4 van 9"; voor de andere bronnen is geen maximum bekend en
  geldt alleen de grens 1 tot 9.
- **Illustraties als SVG, door Claude getekend** (keuze Daniël: geen betaalde beeld-API, geen foto's). Per stap een
  optionele `illustration_svg` (viewBox 0 0 300 150, max 30.000 tekens). De server zuivert elke tekening met
  `SvgSanitizer` (alleen vormelementen en presentatie-attributen; geen script, handlers, links, `<use>`, `<image>`,
  `<style>` of externe verwijzingen; DOCTYPE en entities geweigerd) en slaat alleen de gezuiverde versie op. De app toont
  haar via `<img src="data:image/svg+xml…">`, waarin scripts nooit draaien: twee muren.
- **PWA-onderdeel `recipes`** (standaard alleen eigenaar): tegels per apparaat, lijst, receptpagina met hoeveelheidsschuif
  en kookmodus. De kookmodus toont één stap groot met stand of temperatuur, timer, "klaar als" en een kaart "Straks" met
  de volgende stap. Hoeveelheid (`n`) en stap (`s`) staan in het adres. Timers lopen door als je naar de volgende stap
  gaat; het scherm blijft aan (Wake Lock, valt stil terug als het niet kan).
- MCP-server 1.14.0.

## Gevolgen

- Een nieuw onderdeel in `PwaPart`: bestaande installaties krijgen het zonder migratie met de standaardrollen.
- Foto's zijn niet mogelijk zonder beeld-API; de tekeningen zijn bewust eenvoudig.
- Recepten staan in de gewone database en dus in de bestaande back-ups.

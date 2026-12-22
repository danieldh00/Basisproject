# ADR 0081: Het huis bedienen en indelen

- Status: voorgesteld (stap 5 van 6; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0077, ADR 0078 en ADR 0080 (huispagina, huisbestand, apparaten uit Home Assistant)

## Context

De huispagina kon tot nu toe alleen tonen. De eigenaar wil apparaten bedienen, zelf hun precieze plek kiezen en stroomlijnen verleggen, op alle
schermen hetzelfde. Bestanden kiezen in de instellingen wil hij niet meer. De app-container mag Home Assistant niet bereiken.

## Besluit

- **De server beslist wat mag.** `HouseControl` bepaalt per apparaat: direct (lampen, lichtschakelaars, stekkers, thermostaat), met bevestiging
  (frituurpan, automatiseringen, scripts en stekkers met een naam die op iets gevaarlijks wijst) of nooit (koelkast, vriezer, oven, vaatwasser,
  wasmachine, boiler, server, netwerk, alarm). Zonder `confirmed` weigert de server een opdracht die bevestiging vraagt. Entiteit en service komen
  uit de eigen lijst, nooit van de pagina.
- **Een opdracht is een rij in `house_commands`.** De pagina zet hem klaar, `house:listen` voert hem uit. Te oude opdrachten vervallen: een lamp gaat
  niet minuten later alsnog aan.
- **Een nieuwe stand telt pas als Home Assistant hem meldt.** Tot dan toont de pagina de oude stand met "Bezig…". Blijft de bevestiging uit, dan staat
  dat er, met de reden.
- **Bedienen kan alleen met live waarden.** Oude cijfers of een verbroken verbinding zetten de knoppen uit.
- **De indeling staat apart van het huisbestand**, versleuteld in `house_placings`: één rij per apparaat of stroomlijn met plek, verborgen of route.
  Volgorde: eigen indeling, dan `places` en `routes` uit het huisbestand, dan een automatische plek. Een rij weghalen geeft de automatische plek terug.
- **Automatiseringen en scripts staan standaard niet op de pagina.** De eigenaar vinkt ze aan in de bewerkmodus; tot dan bestaan ze voor de
  bediening niet (404).
- **Het huis zelf verandert via de MCP-koppeling van de eigenaar.** `get-house-file` leest het huisbestand of een deel ervan, `update-house-file`
  wijzigt losse delen. Alle wijzigingen gaan samen door of geen, met dezelfde controle als de upload, en de oude waarden komen terug in het antwoord.
  Alleen de eigenaar ziet deze tools; het logboek krijgt alleen het aantal wijzigingen.
- **Elke bediening werkt ook zonder 3D**, vanuit de lijst met apparaten, en met het toetsenbord.

## Afgewezen

- **De browser rechtstreeks met Home Assistant laten praten:** dan staat het token in de browser.
- **De nieuwe stand meteen tonen en later terugdraaien:** de pagina zou dan iets beweren wat niet bevestigd is.
- **De indeling in het huisbestand schrijven:** een nieuwe maat zou dan de plekken overschrijven, en andersom.
- **De indeling in de browser bewaren:** andere schermen zouden iets anders tonen.

## Gevolgen

- Migratie 0055: tabellen `house_commands` en `house_placings`.
- MCP-server 1.22.0 met twee tools erbij. De indeling van het huis is daarmee leesbaar voor een Claude die met het account van de eigenaar
  verbonden is; intrekken kan bij Instellingen → AI-koppeling.
- Gordijnen, media en sloten zijn niet gebouwd: Home Assistant heeft ze hier niet. Ze staan dan ook niet op de toegangslijst.
- `__tests__/flicker.spec.ts` bewaakt dat twee vlakken van verschillend materiaal nooit op elkaar liggen, want dat flikkert.

# ADR 0088: Iemand taggen in een reactie met @naam

- Status: geaccepteerd (Daniël 2026-12-23: "ik wil een tag kunnen geven", keuze voor `@naam` in een reactie)
- Datum: 2026-12-23
- Bouwt voort op: ADR 0026 (rechten per project), 0044 (mail bij open vraag), 0045 (antwoorden per mail), 0057 (elke taak is een melding), 0079 (push per soort)

## Context

Iemand kreeg alleen vanzelf bericht: bij een open vraag of als er iets te testen was. Gericht iemands aandacht vragen bij een taak kon niet.

## Besluit

- **De tag is gewone tekst** (`@naam`) in de reactie. De server herkent hem (`ReportMentions`). Zo werkt taggen hetzelfde in het dashboard, de
  telefoon-app, een antwoord per mail en via MCP, zonder migratie.
- **Te taggen zijn de eigenaar en de leden van het project**, niet geblokkeerd of verwijderd. Bouwaccounts niet: die hebben geen mail of telefoon.
- **De volledige naam telt altijd, de voornaam alleen als hij uniek is** binnen het project. Bij twijfel wordt niemand getagd.
- **Per getagde persoon een push en een mail** (`NotifyMentioned`), een keer per reactie en nooit aan jezelf. Bij het versturen wordt de toegang
  opnieuw gecontroleerd.
- **Push heeft een eigen soort** (`PushTopic::Mentions`, standaard aan). De mail volgt de bestaande schakelaar van de open vraag.
- **Een tag verandert niets aan de status.** Wachten op akkoord en open vragen blijven zoals ze zijn.

## Gevolgen

- Wie een taak opent krijgt de namen (alleen namen) van de eigenaar en de leden van dat project mee, ook zonder dat zij gereageerd hebben.
- De markering wordt bij het lezen bepaald. Na een naamswijziging of verlies van toegang is een oude tag gewone tekst.
- Alleen reacties: een `@naam` in de beschrijving van een taak of in een reden bij "Niet goed" doet niets.

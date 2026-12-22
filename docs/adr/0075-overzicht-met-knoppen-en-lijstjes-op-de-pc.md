# ADR 0075: Overzicht met knoppen, en Lijstjes op de pc

- Status: geaccepteerd (Daniël 2026-12-22, keuze A uit drie mockups)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0053 (telefoon-app), 0073 (Lijstjes in het dashboard)

## Context

Het dashboard heeft steeds meer onderdelen, maar het startscherm toonde alleen projecten en ideeën. Recepten, wijnkelder en Lijstjes stonden
alleen in de telefoon-app, dus op de pc waren ze niet te vinden.

## Besluit

- **Het startscherm is een pagina met knoppen**, een per onderdeel, met een regel cijfers. Actieve projecten en laatste ideeën staan alleen nog op
  hun eigen scherm. `GET /api/dashboard` geeft daarom alleen nog tellingen. De knoppen werken ook als de cijfers niet laden.
- **Lijstjes krijgt een pc-scherm** op `/lijstjes`: alle lijstjes links, het geopende ernaast. Het paneel toont de schermen van de telefoon-app zelf
  (`src/pwa/views/List*View.vue`) op dezelfde lokale kopie en wachtrij. Zo is er een versie van het gedrag en niet twee.
- **De onderdeelschakelaars van de telefoon-app gelden niet op de pc**: de pc-versie stuurt geen `X-Pwa-Part` mee. De rechten per lijst
  (`ListAccess`) blijven gelden.
- **Recepten en Wijnkelder openen de telefoon-app in de browser.** Die schermen werken op een pc, in een smalle kolom. Hun knoppen verdwijnen als het
  onderdeel Recepten uit staat.
- **Alleen de eigenaar** krijgt het startscherm en Lijstjes op de pc. Leden en receptenaccounts houden Lijstjes in de telefoon-app.

## Gevolgen

- Een wijziging aan een lijstscherm van de telefoon-app is ook op de pc te zien. De opmaak voor de pc staat in `ListsView.vue` onder `.phone-screen`.
- Uitloggen op de pc wist ook de lokale kopie van de lijstjes, net als in de telefoon-app.

# ADR 0068: Smaakquiz voor een startprofiel

- Status: geaccepteerd (Daniël 2026-12-20: quiz in de app met gewone vragen)
- Datum: 2026-12-20
- Bouwt voort op: ADR 0066 (wijnkelder en smaakprofiel)

## Besluit

- **Acht vragen over eten en drinken**, geen wijnwoorden: koffie, grapefruit, zoete drank, pure chocolade, soep of saus,
  gerookt of van de barbecue, rijp fruit, en welke soorten wijn hij weleens lekker vond (meer dan één mag).
- **Vaste regels, geen model.** Elk antwoord wijst naar een kenmerk van het smaakprofiel (1 tot 5, dezelfde schaal als de
  wijnen) of naar een soort wijn; een kenmerk is het gemiddelde van de antwoorden die het raken (`TasteQuiz`). De vragen en de
  puntentelling staan op één plek in de backend; de app haalt de vragen op.
- **Opslag.** Migratie 0043: tabel `wine_quiz`, één rij per gebruiker (`user_id`, `answers` jsonb). Opnieuw doen vervangt
  de antwoorden. `GET` en `PUT /api/wines/quiz`, alleen eigenaar (niet in `RestrictMembers::ALLOWED`).
- **Startprofiel, geen vervanging.** `GET /api/wines/taste` en `get-taste-profile` krijgen `quiz` (kenmerken en soorten, of
  null). "Mijn smaak" toont de quiz apart ("Uit je quiz") met dezelfde gewone zinnen; de oordelen over echte wijnen blijven
  het profiel bepalen. Claude gebruikt de quiz zolang het profiel `none` of `preliminary` is.
- **Naam in de balk.** Het onderdeel "Recepten" heet nu "Keuken" (alleen het label; recepten en wijn staan eronder).

# ADR 0074: Status "Te testen" met akkoord van de melder

- Status: geaccepteerd (Daniël 2026-12-22, TAK-0347); uitgebreid door ADR 0076 (tester per project); "alleen in het dashboard" is vervangen door ADR 0094
- Datum: 2026-12-22
- Bouwt voort op: ADR 0028 (meldingen via MCP), 0033 (melding als kaartje), 0035 (bericht bij open vraag), 0053 (PWA en push), 0057 (elke taak is een melding)

## Context

Een merge komt bij sommige projecten eerst op een testomgeving. De release daarna mag automatisch, maar alleen voor wijzigingen die
de melder heeft goedgekeurd. Het akkoord is dus een poort naar productie: het moet zeker van een persoon komen.

## Besluit

- **Nieuwe status `testing`** ("te testen"), alleen vanuit `building`, `pr_open` of opnieuw vanuit `testing`. `test_instructions` is verplicht,
  `test_url` (https) mag ontbreken omdat niet elke wijziging een scherm heeft. Op het bord staat hij onder "wacht".
- **Akkoord is geen status maar een gegeven** (`approved_by`, `approved_at`). Een goedgekeurde melding blijft op `testing` staan, als "goedgekeurd,
  wacht op release", tot een bouwer hem na de release op `done` zet.
- **Alleen in het dashboard.** `POST /api/reports/{id}/verdict` werkt met de sessie van de melder of de eigenaar. Er is geen MCP-tool voor. De service
  weigert bovendien elke aanroep met een toegangstoken, ook die van de koppeling van de eigenaar zelf, en elk bouwersaccount.
- **Het akkoord hoort bij de geteste versie.** Elke statuswijziging behalve naar `done` wist het. Elke keer aanbieden verhoogt `test_round`; het oordeel
  noemt de ronde die op het scherm stond, dus een oud scherm keurt geen nieuwere versie goed. Een CHECK in de database staat een akkoord alleen
  toe bij `testing` en `done`.
- **"Niet goed"** eist een reden, bewaart die als reactie en zet de melding terug op `accepted` met prioriteit hoog. Kan ook nog na een akkoord.
- **Bericht** via push en mail, met dezelfde schakelaar als de open vraag. Bij een taak zonder melder test de eigenaar.

## Gevolgen

- Projecten zonder testomgeving gaan zoals nu van `pr_open` direct naar `done`; `done` eist geen akkoord. De release zelf moet `approval.state` controleren.
- Een nieuwe push zonder dat de bouwer opnieuw `testing` zet is voor het dashboard onzichtbaar. De skill `melding-bouwen` schrijft dat voor; de
  release hoort het tijdstip van het akkoord te vergelijken met de laatste commit.
- Wie een browser bedient waarin de melder is ingelogd, kan ook op de knop drukken. Daar beschermt dit niet tegen.
- De vorige versie van de app kent `testing` niet; terugrollen terwijl er meldingen op die status staan geeft fouten.

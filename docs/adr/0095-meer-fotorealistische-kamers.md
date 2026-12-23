# ADR 0095: Meer fotorealistische kamers, elk met een eigen bestand

Status: aanvaard, 2026-12-23

## Aanleiding

ADR 0092 bracht één fotorealistische kamer. De eigenaar wil het hele huis zo. Eén bestand voor het hele huis is te groot
voor een upload en voor het geheugen van een telefoon, en één ander meubel zou dan alles opnieuw vragen.

## Besluit

- Elke kamer, of een paar kamers die bij elkaar horen, heeft een eigen kamerbestand met een naam (`woonkamer`) en een
  verdieping. Dezelfde naam vervangt alleen die kamer. Het bestand dat er al stond heet `woonkamer`.
- `GET /api/house/room` geeft de lijst met naam, verdieping en versie. De pagina haalt de delen pas op als ze nodig zijn:
  eerst de open verdieping. Een groot scherm haalt daarna de rest, een telefoon houdt alleen de open verdieping vast.
- Elke kamer rekent zijn eigen licht en belichting uit. Het huis laat weg wat de kamers samen tekenen, elk voor zover die
  kamer al in beeld is.
- Gaat één kamer mis, dan toont het huis die kamer zoals hij was. De andere kamers blijven werken.
- De uploadcode (ADR 0093) hoort nu ook bij één kamer en één verdieping; de afzender kan dat niet meer veranderen.

## Overwogen

- Eén bestand voor het hele huis: tientallen MB, en een telefoon haalt dan alles op voor één verdieping.
- De naam en verdieping uit het bestand laten lezen door de server: dan moet de server het formaat kennen.

## Gevolgen

- `GET`, `POST` en `DELETE /api/house/room` antwoorden met een lijst. Alleen de eigen pagina gebruikt ze.
- Tussen twee kamers kan de helderheid iets verschillen, omdat elke kamer zijn eigen belichting heeft.

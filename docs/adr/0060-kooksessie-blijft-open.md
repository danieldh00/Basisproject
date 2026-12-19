# ADR 0060: Kooksessie blijft open als je het scherm verlaat

- Status: geaccepteerd (Daniël 2026-12-19: "Kook app moet ook als ik de kook sessie verlaat deze actief houden dat ik er naar terug kan gaan op de stap die ik was")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0054 (receptentracker), ADR 0058 (push bij afgelopen timer)

## Besluit

- **Eén kooksessie per toestel**, bewaard in `localStorage` (`cook-session`): recept, gekozen hoeveelheid, huidige stap en
  de stap-timers (eindtijd of resterende seconden). Ze overleeft het verlaten van de kookmodus, het sluiten van de app
  en een herlaad. Een sessie ouder dan 24 uur wordt genegeerd. Geen server en geen migratie: het is toestelstatus.
- **Terug naar de stap.** De kookmodus zonder stap in het adres springt naar de bewaarde stap (en hoeveelheid). Bovenaan
  elk scherm behalve de kookmodus staat een balk "Je kookt nog: <recept> · stap N" die erheen leidt; het kruisje stopt de
  sessie.
- **Einde van de sessie:** "Klaar" op de laatste stap, het kruisje in de balk, of een ander recept starten. Dan worden
  ook de serverpushes (ADR 0058) van lopende timers geannuleerd.
- **Fallback voor ingrediënten per stap.** Heeft geen enkele regel van een recept een `step` (recepten van vóór ADR 0059),
  dan toont de kookmodus de regels die in de staptekst genoemd worden (hele naam, of het eerste woord). Zodra Claude het
  recept bijwerkt met `step`, geldt alleen nog die koppeling.

## Niet gedaan

- Sessie delen tussen toestellen (zou een tabel en een endpoint vragen).

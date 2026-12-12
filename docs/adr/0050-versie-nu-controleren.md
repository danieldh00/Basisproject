# ADR 0050: Versie nu controleren

- Status: voorgesteld (Daniël 2026-12-12, "ik kan bij versie ook niet de nieuwste versie ophalen")
- Datum: 2026-12-12

## Context

De nieuwste versie komt uit een queue-job die elk kwartier draait (ADR 0044). Wie net heeft gemerged en wil bijwerken,
moest wachten of kon niet zien of de controle werkte.

## Besluit

- `POST /api/app/version/check` (alleen ingelogd, 6 per minuut) zet de job direct klaar en geeft 202. Een achtergebleven
  uniek-slot van de job wordt eerst vrijgegeven, zodat de knop nooit stil niets doet.
- Instellingen → Versie krijgt de knop "Controleer op nieuwe versie". De pagina vraagt elke 2 s de versie op en stopt
  zodra `checked_at` veranderd is. Na 30 s zonder nieuw antwoord staat er een melding (queue-worker draait mogelijk niet).
- Geen migratie. De job zelf (GitHub-aanroep in de worker, de app-container heeft geen egress) blijft ongewijzigd.

## Gevolgen

- De knop haalt alleen GitHub-gegevens op. Een nieuwe release verschijnt pas na de releasetag (ADR 0047); een merge zonder
  `changes/`-fragment geeft geen nieuwe versie.

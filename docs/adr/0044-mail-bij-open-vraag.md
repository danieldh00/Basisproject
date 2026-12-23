# ADR 0044: Mail aan melder en eigenaar bij een open vraag

- Status: geaccepteerd (Daniël 2026-12-10: we kijken niet altijd in het dashboard, dus vragen blijven te lang liggen)
- Datum: 2026-12-10
- Bouwt voort op: ADR 0033 (open vraag), 0035 (mail aan de melder)

## Context

Sinds ADR 0035 krijgt alleen de melder een mail. Vraagt een bouwer iets op een melding van een lid, dan bleef de eigenaar
(die ook mag antwoorden, ADR 0041) in het onzekere. Een gebruiker kon de mail niet uitzetten.

## Besluit

- Bij "vraag open" gaat er een mail naar de melder én naar de eigenaar, nooit naar wie de vraag stelt, en één keer als
  melder en eigenaar dezelfde zijn. Zelfde job, vertraging en controles als ADR 0035; de job krijgt de ontvanger mee.
- Per gebruiker een schakelaar (`users.notify_questions`, standaard aan) onder Instellingen > Account en beveiliging,
  `GET|PUT /api/account/notifications`. Migratie 0026, alleen toevoegen.
- De mail bevat de vraag en een link; antwoorden kan alleen in het dashboard (de mail zegt dat).
- Kanaal: alleen mail via Graph. WhatsApp Cloud API afgewezen: betaald per template-bericht buiten het 24-uursvenster
  (Daniël: te duur), vraagt Meta Business-verificatie en een eigen nummer. Telegram of web push kan later, niet nu.

## Gevolgen

- Een taak (geen melding) die op "wacht" gaat levert nog geen mail op.
- (Vervangen door ADR 0091: wel bundeling per persoon.) Geen bundeling: één mail per vraag, eerder al beperkt door uniek per melding en ontvanger (5 min).

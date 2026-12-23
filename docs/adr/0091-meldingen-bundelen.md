# ADR 0091: Vragen en tests gebundeld melden

- Status: geaccepteerd (Daniël 2026-12-23: bij 32 opgepakte taken komen er in een paar uur 32 meldingen en mails; één
  uur bundelen is te kort, twee uur is goed)
- Datum: 2026-12-23
- Bouwt voort op: ADR 0044 (mail bij open vraag), 0053 (push), 0074 en 0076 ("te testen")

## Context

Elke open vraag en elke taak op "te testen" gaf een eigen push en mail. Pakt een bouwer een hele reeks taken op, dan
loopt de telefoon en het postvak vol en leest niemand ze meer.

## Besluit

- **Per persoon een venster van twee uur** (`ReportNotices::WINDOW_MINUTES`). De eerste vraag of test gaat meteen en opent
  het venster. Wat daarna komt wacht in `report_notices` (migratie 0057) en gaat als één push en één mail weg als het
  venster om is; dat bericht opent het volgende. Is het twee uur stil, dan gaat de volgende weer meteen.
- `reports:send-notices` draait elke minuut in de scheduler en geeft klare bundels aan de queue (`SendReportBundle`).
- **Opnieuw gelezen bij het versturen.** Beantwoord, beoordeeld, geen toegang meer of geblokkeerd: valt eruit. Blijft er
  niets over, dan komt er geen bericht en gaat er geen nieuw venster in.
- **Blijft er één over, dan is het de gewone mail** over die taak. Antwoorden per mail op een vraag blijft zo werken. Een bundelmail
  heeft geen TAK-code in het onderwerp en zegt dat antwoorden niet kan.
- De keuze per soort push (ADR 0079) en de mailschakelaar (ADR 0044) blijven gelden, ook binnen een bundel.
- **Altijd direct**: tags met @naam, storingen en herstel, kooktimers en beveiligingsmails.

## Gevolgen

- Een vraag kan tot twee uur wachten voordat de melder bericht krijgt; de bouwer wacht dan mee. In het dashboard staat hij meteen.
- Een nieuwe melding (push aan de eigenaar) wordt niet gebundeld; die is per gebruiker uit te zetten.

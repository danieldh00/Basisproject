# ADR 0041: Reactie van de eigenaar op een vraag van de bouwer is een antwoord

- Status: geaccepteerd (Daniël 2026-12-09, na TAK-0005: zijn instructie aan de bouwer bleef op "vraag open" staan)
- Datum: 2026-12-09
- Bouwt voort op: ADR 0033 (melding als kaartje, open vraag), 0035 (bouwer terug naar akkoord)

## Context

Een bouwer zet een melding op "vraag open" om iets aan de melder te vragen. Alleen een reactie van de melder beëindigde
die vraag. Reageerde de eigenaar (die ook als besluitnemer voor de bouwer optreedt, bijvoorbeeld "ga voor optie 1"), dan
bleef de melding op "wacht op de melder" staan en bleef de bouwer wachten.

## Besluit

- Een reactie van de **eigenaar** beëindigt een open vraag als iemand anders dan de eigenaar de melding op "vraag open"
  zette (`ReportThread::answersQuestion`): de melding gaat terug naar akkoord en de open-vraagbalk verdwijnt. Stelde de
  eigenaar de vraag zelf (status of mockup-optie), dan blijft hij open tot de melder antwoordt.
- Reacties van andere leden en reacties van de bouwer beëindigen een vraag niet; alleen de bouwer stelt een vraag aan de melder.
- `open_question.owner_answers` (API) laat de eigenaar zien dat zijn reactie telt: tekst bij de open vraag en
  hinttekst bij het reactievak. Geen schakelaar "antwoord / vraag aan melder": de eigenaar kan een vraag aan de melder
  stellen via de statusknop.
- Geen migratie. Een melding die al in deze toestand staat zet de eigenaar met "Terug naar akkoord" terug.

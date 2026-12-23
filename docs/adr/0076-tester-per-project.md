# ADR 0076: Tester per project

- Status: geaccepteerd (Daniël 2026-12-22, TAK-0358); "nooit met een token" is vervangen door ADR 0094
- Datum: 2026-12-22
- Bouwt voort op: ADR 0026 (gebruikers en rechten per project), 0074 ("te testen" met akkoord van de melder)

## Context

Volgens ADR 0074 keurt alleen de melder of de eigenaar een melding goed. Meldingen van de eigenaar wachten daardoor altijd op de eigenaar, en
één zo'n melding houdt een hele release tegen. Het akkoord van één aangewezen persoon moet genoeg zijn.

## Besluit

- **Een vinkje op het lidmaatschap**: `project_members.is_tester` (migratie 0050). Geen nieuwe rol en geen nieuwe tabel. Vervalt het project
  voor het lid, dan vervalt het vinkje mee; het komt niet vanzelf terug.
- **Alleen de eigenaar zet het**, bij Instellingen → Gebruikers, achter de wachtwoordbevestiging zoals elke rechtenwijziging. Het logboek
  krijgt `team.tester_changed`.
- **Alleen voor leden.** Wordt iemand bouwer of recepten-gebruiker, dan wist de server het vinkje. `Reports::mayJudge` eist bovendien de rol lid,
  dus een vinkje in de database helpt een bouwer niet.
- **Aanvullend recht.** De melder en de eigenaar mogen blijven oordelen; één akkoord is genoeg. Zonder tester verandert er niets.
- **De poort blijft gelijk**: alleen met een sessie in het dashboard, nooit met een token. De echte beoordelaar en het tijdstip worden bewaard.
- **Bericht en teller**: alle testers van het project krijgen push en mail naast de melder, en de melding telt bij hen als "wacht op jou".
- **`may_judge`** in het antwoord van het dashboard bepaalt of de knoppen er staan. MCP geeft het veld niet terug; de MCP-velden zijn ongewijzigd.

## Gevolgen

- Een tester kan een release vrijgeven zonder de eigenaar. Dat is de bedoeling, maar geef het vinkje dus alleen aan wie dat mag.
- Een tester mag ook eigen meldingen goedkeuren; dat mocht als melder al.

## Aanvulling 2026-12-23: de eigenaar krijgt geen bericht als er een tester is

Heeft het project een actieve tester, dan krijgt de eigenaar geen push of mail meer over "te testen", ook niet bij een
eigen melding. Zonder actieve tester (of als die geblokkeerd is) krijgt de eigenaar het bericht nog wel, bij een eigen
melding of een taak zonder melder. Goedkeuren en de teller "wacht op jou" blijven voor de eigenaar zoals ze waren.

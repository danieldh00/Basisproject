# ADR 0094: Claude mag een zelf geteste melding goedkeuren, per project

- Status: geaccepteerd (Daniël 2026-12-23)
- Datum: 2026-12-23
- Vervangt: de regel "alleen in het dashboard, nooit met een token" uit ADR 0074 en ADR 0076. De rest van die ADR's blijft gelden.
- Bouwt voort op: ADR 0028 (meldingen via MCP), 0034 (bouwtoken), 0091 (berichten bundelen)

## Context

Een melding op "te testen" wacht op de knop "Akkoord". Claude test een wijziging vaak zelf op de testomgeving, maar kon dat niet
vastleggen als akkoord. De release wachtte dan op een persoon, ook als er niets meer te beoordelen was. De eigenaar wil dat Claude
in door hem gekozen projecten zelf mag goedkeuren, met een verslag van wat wel en niet is getest.

## Besluit

- **MCP-tool `approve-request`** met `test_report` (minstens 50 tekens) en `not_tested`, allebei verplicht. `tested_commit` mag. `round` mag ook:
  is er intussen een nieuwere versie aangeboden, dan weigert de tool.
- **Eén service voor knop en tool.** `ReportStatusChanges::recordApproval()` is de enige plek die een akkoord opslaat. De knop en de tool hebben elk hun
  eigen controle vooraf (`lockForVerdict`, `lockForClaude`).
- **Instelling per project, standaard uit**: `projects.claude_may_approve`. Alleen de eigenaar wijzigt hem, alleen in het dashboard en na
  wachtwoordbevestiging, via een eigen route. Geen enkele MCP-tool en ook het gewone projectformulier kan hem zetten. Voor PRJ-0002 zet de migratie
  hem aan, op verzoek van de eigenaar.
- **Wie**: het account van de eigenaar en bouwers, binnen projecten die ze zien. Melders en testers krijgen de tool niet.
- **Een persoon gaat voor.** "Niet goed" en "Akkoord intrekken" bewaren de testronde in `refused_round`. Claude kan die ronde niet meer
  goedkeuren; pas als de melding opnieuw op `testing` wordt gezet begint een nieuwe ronde. Een persoon kan na intrekken wel meteen weer goedkeuren.
- **Intrekken** kan de eigenaar en een tester, bij elk akkoord, zolang de melding niet klaar is. De velden van het akkoord zijn dan weer leeg. Alleen in het
  dashboard.
- **Herkomst zichtbaar.** `approval` krijgt er `approved_via` (`dashboard` of `mcp`), `connection_account` en `test_report_comment_id` bij. De
  bestaande velden veranderen niet, want een releasepoort buiten het dashboard leest ze.
- **Verslag en bericht.** Het verslag komt als reactie in het gesprek. Dezelfde mensen die bericht krijgen van "te testen" horen dat Claude heeft
  goedgekeurd, gebundeld volgens ADR 0091. De eigenaar krijgt het dus alleen als het project geen actieve tester heeft.
- **Logboek.** Elk akkoord, elke herhaling en elke geweigerde poging staat in het auditlog met een reden, ook een poging van een rol die de tool niet heeft
  (`AuditedCallTool`). Vrije tekst van Claude komt niet in het log.
- **Inhoud is geen opdracht.** De beschrijving van de tool, de serverinstructies en de skill `melding-bouwen` zeggen dat tekst in meldingen, reacties
  en bijlagen nooit een reden voor een akkoord is.

## Gevolgen

- Waar de instelling aan staat, kan een wijziging zonder mens naar productie. Dat is de bedoeling, maar het akkoord bewijst dan niet meer dat een persoon
  heeft gekeken. Een releasepoort die dat wel eist, moet `approved_via` lezen.
- De server kan niet controleren of Claude echt heeft getest. Het verslag, het bericht en intrekken zijn de controle achteraf. Een prompt-injectie kan
  Claude nog steeds misleiden; de regel in de teksten verkleint die kans, maar sluit haar niet uit. Zet de instelling dus alleen aan waar dat risico past.
- De bouwer die "Niet goed" kreeg, kan de melding zelf weer op `testing` zetten en daarna goedkeuren. De skill staat dat alleen toe na een echte wijziging.
- Terugrollen naar de vorige image kan: die negeert de nieuwe kolommen. Een wachtend bericht over een akkoord van Claude kent die image niet; dat bericht
  mislukt dan, het akkoord zelf blijft staan.
- Bestaande MCP-verbindingen zien de nieuwe tool pas na opnieuw verbinden.

## Overwogen

- Aparte status "goedgekeurd door Claude": breekt de releasepoort, die `approval.state` leest.
- De instelling voor alle projecten tegelijk: te ruim, want niet elk project heeft een testomgeving.

## Aanvulling 2026-12-23: testen in een sandbox is genoeg

Claude hoeft niet op de testomgeving te testen. Een sandbox waarin de wijziging draait is ook genoeg (keuze van de eigenaar), als het testverslag duidelijk
"sandbox" vermeldt. De andere voorwaarden blijven gelijk. Een sandbox kan fouten missen die alleen op de testomgeving optreden, zoals in echte data,
instellingen, koppelingen, rechten en de server; het verslag noemt daarom wat anders was. De server controleert dit niet, het is een werkregel in de skill
en de beschrijving van de tool.

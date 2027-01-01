# ADR 0038: Eén Claude-review per PR, alleen blokkerende bevindingen

- Status: geaccepteerd (Daniël 2026-12-09: "er worden echt veel te veel claude review loops gedaan",
  "oneindig nitpicks, is echt niet nodig")
- Datum: 2026-12-09
- Wijzigt: ADR 0004 (Claude-reviews via het abonnementstoken)

## Context

De Claude code review en Claude security review draaiden bij elke push naar een PR (`synchronize`). De code review
plaatste ook opmerkingen over stijl en leesbaarheid als inline-draadjes. De ruleset eist dat alle reviewdraadjes
opgelost zijn, en de skill `/pr-afronden` zei "los reviewdraadjes op met een fix". Gevolg: fix, push, nieuwe review,
nieuwe nitpicks, nieuwe fix. Veel rondes, veel verbruik, weinig winst.

## Besluit

- **Eén echte review per PR.** Slaagt een review, dan zet de workflow het label `claude-review-ok` (code) of
  `claude-security-ok` (security). Een volgende push draait dan alleen een poortstap die meteen slaagt; Claude draait
  niet opnieuw. De verplichte checks blijven dus groen op de nieuwe head-commit en auto-merge loopt niet vast.
- **Alleen blokkerend opnieuw.** Faalt een review (blokkerende bevinding), dan komt er geen label en reviewt de
  volgende push opnieuw: precies één controle op de fix.
- **Opnieuw laten reviewen** kan door het label weg te halen (event `unlabeled`).
- **Alleen blokkerende bevindingen.** De code review meldt alleen bugs, beveiliging, kapotte build of tests,
  dataverlies en overtredingen van de harde regels. Geen stijl, naamgeving, formulering of refactorideeën, ook niet
  als suggestie. Eén inline-opmerking per blokkerende bevinding en één korte samenvatting.
- **Threads** fixen alleen blokkerende bevindingen. Overige opmerkingen beantwoorden ze kort of lossen ze op zonder
  wijziging; daarna mergen. Geen fix-review-lus.
- Threads zetten de labels `claude-review-ok` en `claude-security-ok` nooit zelf.

## Gevolgen

- Een push na een geslaagde review wordt niet meer door Claude bekeken. Bewust geaccepteerd: CI, CodeQL, Semgrep,
  Trivy en de vangrails draaien wel bij elke push. Bij een grote wijziging na de review: label weghalen.
- Uitzondering sinds ADR 0110: een PR die `ops/` of `.github/` raakt, krijgt bij elke push een nieuwe review. De poort op de
  Proxmox-host draait `ops/` als root en ziet alleen of de check op de laatste commit groen is.
- De job heeft geen label-filter op jobniveau: een overgeslagen job telt als geslaagd en zou een mislukte review
  overschrijven. Het weghalen van een ander label draait daarom de poortstap opnieuw.
- Deze PR wijzigt `claude-*.yml`, dus de reviews kunnen hier niet slagen (ADR 0004): mergen met de ruleset tijdelijk
  uit.

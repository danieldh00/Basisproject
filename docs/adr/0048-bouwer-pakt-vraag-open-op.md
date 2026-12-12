# 0048 Bouwer pakt een melding op vanuit "vraag open"

Status: aangenomen

## Context

Een melding op "vraag open" kon het bouwaccount niet op "in bouw" of "PR open" zetten. Besluit de eigenaar dat er gebouwd
mag worden zonder dat het antwoord als reactie binnenkomt (of mist de bouwer het), dan bleef de melding hangen.

## Besluit

- `set-request-status` naar "in bouw" mag vanuit "akkoord" en "vraag open". De claim is atomair onder een rijslot: een
  tweede sessie ziet "in bouw" en krijgt de fout "Al opgepakt".
- `link-pr` mag vanuit "akkoord", "vraag open" en "in bouw"; de status wordt "PR open". Een open vraag eindigt daarmee.
- Elke wissel komt als statusregel ("Status: vraag open → in bouw.") onder het account dat hem deed in het gesprek.
- Ongewijzigd: "akkoord" zetten kan alleen de eigenaar (bouwer alleen terug vanuit "in bouw"/"PR open" met reden),
  "afgewezen" vraagt een reden, "klaar" een versie. "PR open" en "klaar" via `set-request-status` blijven geweigerd zolang
  een vraag open staat.

## Gevolgen

MCP-server 1.10.0, geen migratie. Skill `melding-bouwen` beschrijft de overgang.

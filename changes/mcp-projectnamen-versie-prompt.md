---
bump: patch
---

- MCP-koppeling: een project mag nu ook op naam ("AquaTech") of reponaam, niet alleen op code of id. Bij een vage naam die op meer projecten past vraagt de koppeling om de code, en "project niet gevonden" noemt de projecten die je mag gebruiken.
- Live versie op GitHub: een project zonder GitHub-releases toont nu de versie uit zijn manifest (`config.yaml` van een Home Assistant-add-on of `package.json`), met de commits erna.
- Prompt genereren: de prompt verschijnt altijd in een tekstvak met "Opnieuw kopiëren", en kopiëren probeert een tweede methode als de browser het klembord weigert. Werkt ook als de takenlijst niet laadde.

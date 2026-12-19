# ADR 0059: Ingrediënten per stap in de kookmodus

- Status: geaccepteerd (Daniël 2026-12-19: "De kookmodus moet ook de ingrediënten voor die stap weergeven")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0054 (receptentracker)

## Besluit

- `recipe_ingredients.step_position` (migratie 0037, nullable, expand only): het stapnummer waar een regel gebruikt
  wordt. In de API en de MCP-tools heet het veld `step`. Een regel zonder stap blijft alleen in het overzicht staan.
- De kookmodus toont boven de staptekst een kaart "Nodig voor deze stap" met de regels van die stap en de geschaalde
  hoeveelheid, en in de kaart "Straks" een regel "Nodig: …" voor de volgende stap (om alvast af te wegen).
- Eén stap per regel. Wordt iets in twee stappen gebruikt, dan splitst Claude het in twee regels met eigen hoeveelheid.
  De skill `recept-maken` en de toolbeschrijving zeggen dat.
- Bestaande recepten hebben geen `step`: ze tonen niets per stap tot Claude ze bijwerkt met `update-recipe`
  (de ingrediëntenlijst wordt dan als geheel vervangen).
- Niet gedaan: controle dat `step` naar een bestaande stap wijst (een onbekend nummer toont de regel nergens in de
  kookmodus; het overzicht blijft kloppen).

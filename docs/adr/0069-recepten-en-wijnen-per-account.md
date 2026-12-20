# ADR 0069: Recepten en wijnen zijn privé per account

- Status: geaccepteerd (Daniël 2026-12-20: zijn broers moeten eigen recepten en wijnen kunnen opslaan, los van de zijne)
- Datum: 2026-12-20
- Bouwt voort op: ADR 0054 (recepten), ADR 0062 (rol `recipes`), ADR 0066 (wijnkelder), ADR 0026 (rollen)

## Besluit

- **Eigenaar per rij.** Migratie 0044: `recipes.user_id` en `wines.user_id` (uuid, NOT NULL, FK naar `users`, cascade). Bestaande
  rijen gaan naar de eigenaar (oudste account met rol `owner`). Kinder-tabellen (ingrediënten, stappen, foto's, timers) hangen
  aan een recept of wijn en erven de eigenaar daarvan.
- **Eén plek die het afdwingt.** De trait `App\Support\OwnedByUser` (global scope `owned` + `creating`-hook) filtert elke
  query op de ingelogde gebruiker en vult `user_id` bij het aanmaken. Geen controller, catalogus of MCP-tool kan het filter
  vergeten. De eigenaar ziet dus ook alleen zijn eigen spullen. Het id van een ander is een 404.
  Zonder ingelogde gebruiker (queue-jobs, console-commando's, die op een meegegeven id werken) doet de scope niets.
  De foto-routes (`recipes.image`, `wines.image`) hebben geen eigen kolom en controleren eerst het recept of de wijn.
- **Rol `recipes` wordt een kok.** Eigen recepten (lezen, aanmaken, archiveren, kooktimers), eigen wijnkelder
  (lezen, oordeel, fles openen, "Wijn erbij", "Past bij", "Mijn smaak") en een eigen MCP-koppeling met alleen de recept- en
  wijntools en de skills `recept-maken` en `wijn-toevoegen` (`McpRoles::cook()`). Nog steeds geen projecten, meldingen,
  gebruikers of instellingen; `McpRoles::anyone()` sluit de rol uit voor meldingtools. De frontend toont de knoppen en
  schermen nu ook aan deze rol.
- **Niet gedeeld.** Delen tussen accounts is er niet; het model laat dat open (een aparte koppeltabel later, zonder het
  filter te veranderen).
- **Gevolgen.** MCP-server 1.19.0. Elke nieuwe query op `Recipe` of `Wine` is per account; werk dat bewust over alle
  accounts moet (rapportage, migraties) gebruikt `withoutGlobalScopes()`.

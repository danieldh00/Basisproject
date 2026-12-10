# ADR 0043: Skills over MCP

- Status: geaccepteerd (Daniël 2026-12-10: de regels voor melders en bouwers moeten automatisch via de MCP-server bij
  de client komen, zonder dat iemand een prompt plakt of een plugin installeert)
- Datum: 2026-12-10
- Bouwt voort op: ADR 0019 (MCP-koppeling), 0028 (meldingen via MCP), 0037 (taken voor bouwers), 0040 (volledige meldingen)

## Context

De invulregels voor meldingen stonden in de instructies van de server, in de toolbeschrijvingen en in een prompt die
iemand met de hand in zijn project plakte. Schrijfregels voor reacties en de werkwijze van de bouwer stonden alleen in
die plakprompts. Zo komen regels bij sommigen wel en bij anderen niet aan, en een wijziging bereikt niemand vanzelf.

## Besluit

- **Skills over MCP** (extensie `io.modelcontextprotocol/skills`, `skills/list` en `skills/get`, bestanden onder
  `skill://<naam>/…`). `laravel/mcp` 1.3 ondersteunt dit: `DashboardServer::$skills`. De server meldt de extensie zelf
  zodra er skills zijn. Geen migratie, geen nieuwe dependency.
- Drie skills in `backend/resources/mcp-skills/<naam>/SKILL.md`, ze verhuizen mee met elke release van de server:
  - `melding-maken` (eigenaar en leden): de vragen vóór `create-request`, schermafbeeldingen, controle door terug te lezen.
  - `melding-bouwen` (eigenaar en bouwers): meldingen en gewone taken oppakken, statussen, wanneer je terugvraagt.
  - `reactie-schrijven` (iedereen met een rol): maximaal ongeveer 80 woorden, gewone taal zonder id's of HTML-termen,
    opbouw "Wat ik doe / Wat er verandert / Vraag".
- Een skill is per rol zichtbaar zoals een tool (`McpRoles` via `shouldRegister`).
- **De bestaande regels blijven** in de instructies van de server en de toolbeschrijvingen. Een client die geen skills
  laadt, werkt dus nog; de instructies verwijzen naar de skills. Wat in een skill staat en in `ReportTemplate`
  moet gelijk blijven (de tool dwingt de verplichte vragen af, de skill vertelt hoe je ze stelt).

## Niet gedaan

- **Tasks** (achtergrondtaken) en **elicitation**: onze tools zijn korte lees- en schrijfacties; er is geen lange bewerking
  en geen bevestiging die niet al in het gesprek past. Weer bekijken als een tool echt lang gaat duren.
- **File uploads**: schermafbeeldingen gaan nu als base64 in `create-request`. De extensie is nog experimenteel en
  nog niet uitgerold; opnieuw bekijken zodra clients hem ondersteunen.

## Gevolgen

- Een client die skills laadt, krijgt de regels automatisch en actueel; de plakprompts voor melders en bouwers zijn
  niet meer nodig. Op Claude Pro, Max en Ultra staat het aan; op Team moet een beheerder het inschakelen.
- Skills komen pas bij clients aan na een update van de server op apps01.

## Aanvulling 2026-12-10: tool `get-skill` als terugval

Eerste ervaring: een verse Claude-sessie in een ander project zag de skills niet. Skills over MCP is een publieke
bèta die niet in elke client werkt (Claude Code-documentatie, "Where MCP skills are supported"): wel in de terminal
en in lokale sessies van de Desktop-app, **niet** in cloudsessies, `claude -p`, de Agent SDK, GitHub Actions en
connectors in de Desktop-app. Voor Claude Code is ook MCP-revisie 2026-07-28 nodig, en Anthropic houdt de bèta voor
sommige connectors uit. Wij kunnen dat niet sturen.

- Nieuwe tool **`get-skill`** (alle rollen, alleen lezen, versie 1.9.0): geeft de tekst van een skill die de rol mag
  gebruiken, of de lijst zonder argument. Zelfde bestanden en zelfde rolfilter als de skills. Dit is de terugval die
  ook de Home Assistant-koppeling gebruikt; de serverinstructies verwijzen ernaar.
- De skills blijven ook als `skill://`-resources (`resources/list`) en via `skills/list` beschikbaar; clients die ze
  laden, hebben de tool niet nodig.

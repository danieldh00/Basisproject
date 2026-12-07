# ADR 0022: Live artifacts via de MCP-koppeling

- Status: geaccepteerd (uitwerking door Claude, opdracht Daniël 2026-12-07 "bouwen maar")
- Datum: 2026-12-07
- Volgt op: ADR 0019 (MCP-koppeling met eigen OAuth)

## Context

Daniël wil overzichten in claude.ai (artifacts) die bij elke keer openen live uit het dashboard lezen, zoals een
weekoverzicht over alle projecten. Zonder Anthropic API-credits: alles loopt via zijn Claude-abonnement.

Onderzocht (2026-12-07):

- Een artifact op claude.ai kan de connectors van de kijker aanroepen (capability `mcp`, of een dataset van het
  soort "live query" in een dashboard-artifact). De aanroep gaat met de inlog van de kijker via de bestaande
  connector; de pagina ziet geen token. Er is dus geen nieuwe ingang, geen nieuwe auth en geen API-sleutel nodig.
- De bestaande tools geven wel de stand (projecten, taken, ideeën), maar niet wat er in een periode is gebeurd. Een
  pagina zou dan per project `get-project` moeten aanroepen (N+1 over de koppeling) en zelf moeten rekenen.
- MCP-resources worden door artifacts niet gelezen; alleen tools.

## Besluit

- **Eén extra leestool `activity-overview`** (`days` 1 tot 90, standaard 7). Eén aanroep geeft: periode, totalen
  (projecten per status, open taken, afgerond en nieuw in de periode, nieuwe ideeën, aantal stilstaande projecten),
  per project de activiteit (afgerond en nieuw in de periode, laatste activiteit, `stalled`, de laatste tien
  afgeronde taken) en de nieuwe ideeën. Tijden in UTC; de pagina toont Europe/Amsterdam.
- **Gestructureerd antwoord** (`structuredContent`, naast dezelfde JSON als tekst), zodat een pagina het object
  krijgt zonder tekst te ontleden.
- **Nieuw** = aangemaakt in de periode. Taken uit GitHub-issues krijgen hun `created_at` bij de eerste synchronisatie,
  dus na het koppelen van een repo tellen alle bestaande issues één periode als nieuw. Bewust zo gelaten: het is
  eenmalig en het issue-aanmaakmoment wordt niet opgeslagen. De lijst nieuwe ideeën stopt bij 50; het aantal is exact.
- **Stilstand**: een actief project zonder wijziging aan project of taken in 14 dagen (`ProjectActivity::STALL_DAYS`).
  Taken worden hard verwijderd (ADR 0016): alleen taken opruimen telt dus niet als activiteit.
- **Modulegrens**: de tool gebruikt de nieuwe dienst `ProjectActivity` (domein Project) en
  `IdeaOverview::createdSince` (domein Idea), nooit hun models. Vast aantal queries (zes: vier op projecten en
  taken, twee op ideeën), geen `SELECT *`.
- **Geen migratie**, geen nieuwe rechten: de tool valt onder dezelfde scope, limiet (60 per minuut) en 2FA-eis als de
  andere tools. Alleen lezen, dus geen auditregel (zoals de andere leestools).
- **Voorbeeld-artifact**: een weekoverzicht als dashboard-artifact op claude.ai dat `activity-overview` live aanroept.
  Het artifact staat in Daniëls claude.ai-account, niet in de repo (de repo is publiek).

## Alternatieven

- **Alleen de bestaande tools gebruiken**: werkt voor een stand, niet voor "wat is er deze week gebeurd", en kost
  een aanroep per project.
- **Een eigen openbaar rapport-endpoint**: een tweede ingang buiten Access; afgewezen.
- **Artifact met de Anthropic API laten samenvatten**: kost API-credits; afgewezen.

## Gevolgen

- Een artifact werkt alleen voor wie zelf de connector heeft gekoppeld (Daniël). Wie het artifact gedeeld krijgt
  zonder connector, ziet geen cijfers.
- Een nieuw overzicht vraagt meestal geen nieuwe tool: eerst kijken of `activity-overview` of de bestaande tools het
  geven (beslisladder).

# 0051 MCP in het Engels

Status: aangenomen (2026-12-13, Daniël)

## Context

Alles wat de bouwer- en melder-Claude via `/mcp` ontvangt (tool-beschrijvingen, instructies, skills, uitvoer) was Nederlands. Engels kost minder tokens en de bouwer leest Engels.

## Besluit

- `/mcp` draait onder locale `en` (`UseEnglishLocale`, `lang/en/{mcp,reports}.php`); de SPA blijft Nederlands.
- Tools, instructies en skills zijn Engels. Skillnamen (`melding-maken`, ...) en tool- en argumentnamen blijven gelijk, zodat bestaande routines blijven werken.
- De gebruiker praat Nederlands met zijn Claude; de skills en `create-request`/`add-task` laten Claude alles wat naar het dashboard gaat in het Engels schrijven (UI-labels en foutmeldingen letterlijk). Antwoorden van de bouwer aan de melder blijven in de taal van de lezer.
- MCP-uitvoer toont statuswaarden (`accepted`, `question`, `building`, `pr_open`, `done`, `rejected`); invoer accepteert nog steeds de Nederlandse labels. Ook `bug|wish`, `low|normal|high` en `phone|pc|both` werken naast de Nederlandse waarden.
- Koppen in nieuwe meldingen zijn Engels. Bestaande data en statusregels in gesprekken worden niet vertaald.
- CLAUDE.md-bestanden zijn Engels; docs, PR-teksten en communicatie met Daniël blijven Nederlands.

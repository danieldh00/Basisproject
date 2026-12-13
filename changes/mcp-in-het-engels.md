---
bump: minor
---

MCP in het Engels (ADR 0051): tool-beschrijvingen, serverinstructies, skills en tool-uitvoer van `/mcp` zijn Engels (minder tokens). Claude praat Nederlands met de gebruiker, maar schrijft meldingen, taken en reacties voor de bouwer in het Engels; de skills zeggen dat. Statussen in MCP-uitvoer zijn `accepted`, `question`, `building`, `pr_open`, `done`, `rejected` (de Nederlandse namen worden nog gelezen). CLAUDE.md's zijn Engels. Bestaande meldingen en taken blijven zoals ze zijn. MCP-server 1.11.0, geen migratie.

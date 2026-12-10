# ADR 0004: Claude-reviews via het abonnementstoken

- Status: geaccepteerd
- Datum: 2026-12-06

## Context

Daniël gebruikt een token van zijn Claude-abonnement (`claude setup-token`), geen API-sleutel.
Als API-sleutel meegegeven gaf dat 401 "Invalid API key". `anthropics/claude-code-security-review`
accepteert alleen een API-sleutel.

## Besluit

- Beide reviews draaien op `anthropics/claude-code-action` met `claude_code_oauth_token`
  uit het secret `CLAUDE_CODE_OAUTH_TOKEN`.
- De security review is een eigen prompt (OWASP ASVS L2, alleen de wijzigingen van de PR) met
  gestructureerde uitvoer; de job faalt bij bevindingen of als de review niet afrondt.

## Gevolgen

- `claude-code-action` draait alleen als het workflowbestand identiek op `master` staat.
  Een PR die `claude-code-review.yml` of `claude-security-review.yml` wijzigt, kan die checks dus
  niet halen: zo'n PR merge je met de ruleset tijdelijk uit. Houd zulke PR's klein en zeldzaam.
- Sinds ADR 0038 draait per PR één echte review; latere pushes worden overgeslagen na een geslaagde review.

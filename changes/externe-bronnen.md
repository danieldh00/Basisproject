---
bump: minor
---

Externe bronnen (backend): koppel andere apps via een zelfbeschrijvende admin-API. Het dashboard spiegelt hun collecties elke 5 minuten, en wijzigingen gaan via de queue terug met versiecontrole en conflictmelding. Per bron een eigen geheimenmap op de server (`secrets/external_sources/<geheimnaam>/`).

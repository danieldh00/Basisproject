---
bump: minor
---

Externe bronnen: koppel andere apps via een zelfbeschrijvende admin-API. Onder "Bronnen" staan de bronnen met hun collecties. Elke collectie heeft een tabel met zoeken, een zijpaneel met een formulier dat uit de beschrijving van de bron komt, en een Excel-export. Het dashboard spiegelt de gegevens elke 5 minuten. Wijzigingen gaan via de wachtrij terug naar de bron, met versiecontrole en een melding bij een conflict. Elke bron heeft een eigen geheimenmap op de server (`secrets/external_sources/<geheimnaam>/`).

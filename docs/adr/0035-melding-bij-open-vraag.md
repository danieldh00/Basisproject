# ADR 0035: Melding bij een open vraag, en een melding terugzetten door de bouwer

- Status: geaccepteerd (Daniël 2026-12-09: "er moet dan ook een melding komen"; aanvulling 07:18 over terugzetten)
- Datum: 2026-12-09
- Bouwt op: ADR 0028 (meldingen via MCP), ADR 0033 (melding als kaartje, open vraag)

## Context

Een open vraag staat sinds ADR 0033 duidelijk in de melding, maar de melder moest zelf gaan kijken. Daarnaast kon een
bouwer (de eigen Claude van een project) een melding niet terugzetten naar "akkoord" als een PR zonder merge werd
gesloten; hij zette hem dan op "vraag open", waardoor de eigenaar een vraag kreeg die geen vraag was.

## Besluit

- **Teller in het menu**: naast Meldingen staat het aantal meldingen met een open vraag aan de ingelogde gebruiker
  (`GET /api/reports/waiting`, alleen projecten die hij mag zien). Eigenaar en lid zien hem, een bouwer niet. De SPA
  ververst de teller bij elke navigatie en als het venster de focus terugkrijgt; geen polling.
- **Mail aan de melder**: als een ander dan de melder de status op "vraag open" zet, gaat er een job in de wachtrij
  (`NotifyReporterOfQuestion`, na de commit, één minuut vertraagd, uniek per melding voor vijf minuten). De job kijkt bij
  het uitvoeren opnieuw: staat de vraag nog open, is de melder niet geblokkeerd of verwijderd en ziet hij het project nog,
  dan krijgt hij een mail met de vraag (zelfde tekst als het blok "Open vraag") en een link naar het kaartje. De vertraging
  geeft de bouwer de tijd om de vraag als reactie te plaatsen, en voorkomt een mail als de vraag direct beantwoord is.
- **Terugzetten door de bouwer**: `set-request-status` mag "in bouw" en "PR open" terugzetten naar "akkoord", alleen met
  een reden. De reden komt in de statusregel ("Status: PR open → akkoord (PR gesloten zonder merge).") en staat zo in het
  gesprek. Vanuit "PR open" vervalt de gekoppelde PR (`pr_number`, `pr_url`), zodat "PR open" weer een nieuwe `link-pr`
  vraagt; de regel "PR #… gekoppeld" blijft in het gesprek. Vanuit "vraag open" blijft terug naar akkoord iets voor de eigenaar of het antwoord van de melder.

## Gevolgen

- Een mail gaat via de bestaande mailer (Graph); faalt hij, dan probeert de job het later opnieuw (5 pogingen).
- De teller is een hint: lukt het ophalen niet, dan blijft de laatste waarde staan en blijft de inbox de bron.
- Geen nieuwe tabel of migratie.

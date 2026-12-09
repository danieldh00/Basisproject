# ADR 0029: Scherm Meldingen in het dashboard

- Status: geaccepteerd (ontwerp "Meldingen C, inbox met gesprek" gekozen door Daniël 2026-12-07)
- Datum: 2026-12-09
- Bouwt op: ADR 0026 (lid en bouwer), ADR 0028 (meldingen via MCP)

## Context

Meldingen (ADR 0028) bestonden alleen via MCP. De melder moet ook in het dashboard kunnen zien wat er met zijn melding
gebeurt, reageren en een mockup-optie kiezen; de eigenaar wil overzicht en kan een melding afwijzen of terugzetten.

## Besluit

- **Scherm `/meldingen`** (ontwerp C): links een inbox, met bovenaan "Wacht op jou" (een open vraag op een melding die je
  zelf deed), rechts het gesprek met de melding, schermafbeeldingen, opties groot naast elkaar en een reactieveld.
  Filter Open, Afgesloten of Alles. Op een smal scherm staat het gesprek boven de lijst.
- **API** onder `/api/reports` met dezelfde service `Reports` als de MCP-tools: lijst, één melding, afbeelding, nieuwe
  melding, reactie, optie kiezen (`/choice`) en status (alleen eigenaar). Zichtbaarheid per project zit in de service;
  een melding van een ander project is 404.
- **Rollen**: eigenaar en lid. `RestrictMembers` laat een lid alleen de leesroutes, melden, reageren en kiezen door, niet
  `reports.status`. Een bouwer heeft geen schermen en werkt alleen via MCP (blijft 403).
- **Kies deze optie**: alleen de melder (of de eigenaar) en alleen bij "vraag open". Eén transactie plaatst de reactie
  "Ik kies optie B: …" en zet de melding terug op akkoord.
- **Eigenaar in het scherm**: alleen terug naar akkoord (of heropenen) en afwijzen met reden. Oppakken, PR koppelen en
  klaar melden blijven bij de bouwer via MCP.
- **Veilig tonen**: alle tekst (titel, beschrijving, reacties, optietitels) als tekst (`{{ }}`), nooit `v-html`.
  Links alleen naar `https://claude.ai`/`claude.com` (artifact) en `https://github.com` (PR). Afbeeldingen komen van
  `/api/reports/{id}/attachments/{id}` met het opgeslagen type (altijd opnieuw gecodeerd PNG, JPEG of WebP), `nosniff`,
  `Content-Security-Policy: default-src 'none'; sandbox` en `Cache-Control: private`. Caddy zet zijn algemene CSP alleen als de app er geen meestuurt (`?Content-Security-Policy`), zodat deze strengere header ook in productie de browser bereikt.
- **Audit**: `reports.created`, `reports.commented`, `reports.option_chosen`, `reports.status_changed`, alleen met id's.
- Geen migratie.

## Gevolgen

- Een schermafbeelding uploaden in het scherm gaat als base64 in JSON, met dezelfde grenzen als MCP (5 stuks, samen 5 MB).
- Leden zien hun eigen koppeling nog niet en kunnen hem niet zelf intrekken: dat blijft vervolgwerk.

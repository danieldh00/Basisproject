# ADR 0028: Meldingen via MCP

- Status: geaccepteerd (opzet akkoord Daniël 2026-12-07; GitHub-issuesync vervallen, alleen MCP)
- Datum: 2026-12-07
- Bouwt op: ADR 0019 (MCP-koppeling), ADR 0026 (lid en bouwer)

## Context

Een compagnon wil bugs en wensen voor een project melden vanuit zijn eigen Claude. Een eigen Claude van het project
(bouwer) pakt ze op. De repo van dat project is openbaar, dus meldingen en schermafbeeldingen mogen niet in GitHub-issues;
ze blijven in het dashboard.

## Besluit

- **Domein `Report`** met tabellen `reports` (code TAK-0001 uit een identity-kolom), `report_comments` (het gesprek,
  ook elke statuswijziging) en `report_attachments` (schermafbeeldingen en mockup-opties A tot H).
- **Statussen**: `akkoord` (elke nieuwe melding, geen handmatige goedkeuring), `vraag open`, `in bouw`, `PR open`, `klaar`
  (versie verplicht) en `afgewezen` (reden verplicht). Nooit terug naar `akkoord`, behalve: een reactie van de melder op een
  open vraag (ook de eigenaar alleen als hij zelf de melder is), de eigenaar die een open vraag met de hand beëindigt of een blijven hangende melding "in bouw" of "PR open" (PR gesloten zonder merge) teruggeeft (anders blijft een melding
  van een vertrokken melder hangen), en de eigenaar die een afgesloten melding heropent. `in bouw` alleen vanuit `akkoord`, als
  één voorwaardelijke update: twee bouwsessies kunnen hem niet allebei oppakken. `link-pr` zet de status op `PR open`; zolang er een vraag openstaat kan PR open of klaar niet (afwijzen wel, want soms antwoordt de melder nooit);
  een optie toevoegen zet hem op `vraag open`. CHECK-constraints in de database bewaken type, status, versie en reden.
- **Tools per rol** via `shouldRegister()` (`McpRoles`): een tool die niet bij de rol hoort staat niet in `tools/list`
  en is niet aan te roepen. Eigenaar: alles. Lid: `create-request`, `list-open-requests`, `get-request`,
  `comment-request`. Bouwer: de drie leestools plus `set-request-status`, `link-pr`, `add-attachment`. De service filtert
  daarnaast elke melding op de projecten van de gebruiker (`project_members`); een melding van een ander project is
  "niet gevonden".
- **Koppelen**: `RestrictMembers` laat leden en bouwers door op `/mcp` (route `mcp`) en op de OAuth-toestemming; de SPA
  laat ze de pagina `/koppelen` openen. Elk account koppelt zijn eigen connector met eigen tokens, los in te trekken.
- **Afbeeldingen**: base64 via MCP, hoogstens 5 MB per afbeelding en bij `create-request` samen 5 MB (een aanroep is één HTTP-body, `post_max_size` 8M). Het type komt uit de bytes (`getimagesizefromstring`), alleen PNG,
  JPEG en WebP, met grenzen op afmetingen en pixels (16 MP, ruim binnen een memory_limit van 256M) vóór het decoderen. Daarna opnieuw gecodeerd met de PHP-extensie
  gd: EXIF, metadata en verstopte bytes verdwijnen (ook de EXIF-oriëntatie: een alleen via EXIF gedraaide telefoonfoto komt gekanteld binnen; bewust buiten scope, het gaat om schermafbeeldingen). Opslag als base64 in de database (geen volume, gaat mee in elke
  back-up). Geen HTML-upload; een link naar een claude.ai-artifact mag als extra bij een optie.
- **Audit**: elke schrijfactie via MCP geeft `mcp.report_created|report_commented|report_status_changed|report_pr_linked|report_option_added`
  met alleen id's.

## Gevolgen en risico

- Nieuwe extensie gd in het image (Dockerfile) en in CI. Geen nieuwe Composer-dependency.
- Leden en bouwers hebben nu een werkende MCP-koppeling: de rolcontrole zit in elke tool. Een nieuwe tool zonder
  `shouldRegister()` zou voor iedereen zichtbaar zijn; de bestaande eigenaartools hebben `McpRoles::owner()` en een test
  controleert de lijst per rol.
- Afbeeldingen in de database maken de tabel groter (5 schermafbeeldingen en 8 opties per melding, elk tot 5 MB).
  Bij groei: verhuizen naar opslag op schijf.
- Het scherm Meldingen (inbox met gesprek, knop "Kies deze optie") volgt in een aparte PR.

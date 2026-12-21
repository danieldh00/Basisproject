# ADR 0072: Statusmonitor, vervolg: dempen, certificaten, Overzicht-tegel en MCP

- Status: geaccepteerd (Daniël 2026-12-21: alle vier de suggesties bij ADR 0071)
- Datum: 2026-12-21
- Bouwt voort op: ADR 0071 (statusmonitor), ADR 0019 (MCP)

## Besluit

- **Onderhoud dempen** (migratie 0046, kolom `monitors.muted_until`). Een gedempte monitor wordt gewoon gecontroleerd en de toestand blijft zichtbaar, maar er komen geen tickets, geen mails en geen pushes (ook geen herstelmelding) en logregels worden niet opgepakt (de cursor loopt wel door, dus er komt na het dempen geen vloed). Een storing die tijdens het dempen begint maakt geen incident: is de monitor na afloop nog `down`, dan maakt de eerstvolgende ronde ticket en melding. Maximaal 30 dagen vooruit, zodat een vergeten demping een storing niet voorgoed verbergt; `null` heft het op. Instellen met 1, 4 of 24 uur in het zijpaneel.
- **Certificaatcontrole** voor elk `https`-adres (beide soorten), hooguit elke 6 uur (`ssl_checked_at`, `ssl_expires_at`). Eén TLS-verbinding met volledige verificatie leest de vervaldatum; er wordt niets verstuurd. Mislukt de handshake (verlopen of niet vertrouwd), dan geeft de gewone controle al `tls_error`. Verloopt het certificaat binnen 14 dagen (`Monitor::SSL_WARN_DAYS`), dan komt er één incident van soort `ssl` met ticket en melding; het incident sluit zichzelf zodra het certificaat weer langer geldig is. Een nieuw adres wist de bewaarde vervaldatum.
- **Overzicht-tegel.** Het startscherm toont onder de cijfers een tegel "Status" met de slechtste toestand en de applicaties die aandacht vragen (niet bereikbaar, beperkt, certificaat verloopt). Zonder monitors of bij een laadfout verschijnt de tegel niet. Leden zien alleen hun eigen projecten (zelfde endpoint als het Status-scherm).
- **MCP-tool `list-monitors`** (alleen eigenaar, alleen lezen, serverversie 1.20.0): alle monitors met toestand, laatste fout, uptime, versie, certificaatdatum en einde van de demping, optioneel per project, plus `worst_state`. Beheren blijft in het dashboard (geen tokens of adressen wijzigen via MCP).

## Gevolgen

- Een gedempte monitor die echt stuk gaat meldt pas na afloop; wie dat niet wil, dempt korter.
- De certificaatcontrole leest alleen de vervaldatum van het adres dat de monitor al aanroept; een certificaat van een ander adres of een tussenstation wordt niet gezien.

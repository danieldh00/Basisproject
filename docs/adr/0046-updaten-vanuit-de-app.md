# ADR 0046: Updaten vanuit de app

- Status: voorgesteld (Daniël 2026-12-10, "ik wil de app ook kunnen updaten via de app")
- Datum: 2026-12-10

## Context

De stack werkt zichzelf elk kwartier bij (timer, servertaak 0002). Instellingen → Versie toont of er een update is
(ADR 0044), maar wachten tot de timer loopt is vervelend. Daniël wil de update meteen kunnen starten vanuit de app, zoals
de AquaTech-app dat kan. Die doet het zo: de app krijgt geen Docker-socket of rootrechten, schrijft alleen een
aanvraagbestand in een gedeelde map, een systemd-path-unit start het hostscript en het script meldt de voortgang in een
statusbestand dat de app alleen leest.

## Besluit

Zelfde patroon, kleiner:

- **De app doet niets zelf.** `POST /api/app/update` (alleen eigenaar, na bevestiging met wachtwoord, 5 per 10 minuten,
  audit `app.update_requested`) zet `update/request/request.json` neer, met alleen een tijdstip en een ja/nee `force`.
  `GET /api/app/update` leest `update/status/run.json`.
- **Twee mappen naast `secrets/`** in de stackmap, als bind mounts in het `app`-container: `update/request` (van uid 82,
  schrijfbaar) en `update/status` (van root, alleen-lezen in de app). Geen nieuwe env-variabele in `.env`; het pad volgt
  uit `SECRETS_DIR`. Geen Docker-socket, geen extra rechten, geen extra netwerk.
- **Het hostscript vertrouwt de aanvraag niet.** `dashboard-update@<stack>.path` start dezelfde service als de timer,
  dus servertaak 0002. Die haalt het aanvraagbestand weg vóór alles wat kan falen (symlinks en grote bestanden tellen niet
  als aanvraag), en haalt altijd de nieuwste images van het eigen kanaal; er is geen versie of commando om mee te geven.
  `force` laat alleen eerder mislukte images nog eens proberen, zoals `--force` al deed.
- **Wat 0002 al deed blijft gelden:** pull op digest, migraties via de service `migrate`, herstart met healthcheck,
  bij falen terug naar de vorige images en de mislukte digests overslaan. Migraties zijn achterwaarts compatibel (WERKWIJZE).
- **Voortgang** in `run.json` (bezig, geslaagd, mislukt, ongewijzigd; stap; vaste teksten, geen invoer van buiten); de
  app saneert alles en telt een "bezig" van meer dan 30 minuten als mislukt. Een timer-run zonder nieuwe images schrijft niets.
- **Scherm:** knop "Nu updaten" onder Instellingen → Versie, actief bij een beschikbare update, "Opnieuw proberen" na een
  mislukte run, met voortgang die elke 3 seconden ververst; het wegvallen van de verbinding tijdens de herstart wordt opgevangen.
- **0002 houdt de units zelf bij** (service, timer en path uit de repo, `daemon-reload`, path-unit aanzetten), zodat latere
  wijzigingen aan de units geen servertaak meer vragen.
- Geen onderhoudsmodus en geen vooraf-back-up (de back-ups zijn nog niet ingericht, ADR 0010); de onderbreking is de
  herstart van de containers. Komen back-ups, dan wordt `0004` een stap voor de herstart.

## Gevolgen

- **Eenmalige actie op de server** (alleen de eerste keer): de compose-wijziging en de path-unit komen via servertaak 0003
  met de SHA van de merge-commit. Daarna werkt de knop; latere wijzigingen aan de units gaan vanzelf mee.
- Zonder die stap toont de pagina dat updaten vanuit de app nog niet is ingericht; de timer blijft werken.
- Geen nieuwe dependency, geen migratie.

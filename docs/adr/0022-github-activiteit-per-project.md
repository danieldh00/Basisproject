# ADR 0022: GitHub-activiteit en live versie per project

- Status: geaccepteerd (keuze Daniël 2026-12-07: ontwerp B "kaart-badges + zijpaneel")
- Datum: 2026-12-07

## Context

Daniël wil per project zien wat er op GitHub gebeurt (laatste commits, open pull requests, CI-status) en welke versie
er live draait. De GitHub App (ADR 0021) heeft alleen *Issues* en *Metadata*. De app-container heeft geen uitgaand
verkeer, en de andere apps op de server zijn vanuit het dashboard niet bereikbaar (geen egress, geen ssh).

## Besluit

- **Ophalen in de queue**: elke 10 minuten (`github:activity`) en direct na koppelen, wijzigen en "Nu synchroniseren"
  haalt `FetchGithubActivityJob` per gekoppeld project op: standaardbranch, 5 laatste commits, open PR's (aantal + 5),
  CI-status, laatste release en het aantal commits na die release. Ongeveer zes verzoeken per project per ronde, ruim
  binnen de limiet van 5000 per uur. Eén rij per project in `project_github_activity` (migratie 0015).
- **CI-status** uit de Actions-runs op de standaardbranch, alleen de runs van de nieuwste commit (zonder pull-request-runs uit forks met dezelfde branchnaam): mislukt gaat voor
  bezig, bezig gaat voor geslaagd; overgeslagen, neutraal, geannuleerd en stale tellen als geslaagd, wachten op goedkeuring (action_required) als bezig; geen runs of alleen runs die niet echt draaiden (geannuleerd, stale, overgeslagen, neutraal) = geen
  status. Een lege repository (GitHub antwoordt 409 op de commits) heeft geen commits, geen fout.
- **Live versie** = de laatste GitHub Release plus het aantal commits erna (bijv. `v1.2.0 + 3`). Dat is wat GitHub
  weet, niet wat de server meldt; de eenvoudigste veilige bron zonder uitgaand verkeer naar de eigen apps. Later
  mogelijk: een health-URL per project (vraagt egress naar die host) of de Deployments-API (vraagt dat elke repo daar
  deployments meldt).
- **Rechten**: de manifest vraagt nu ook *Contents*, *Pull requests* en *Actions* (alle drie lezen). Een bestaande app
  krijgt die niet vanzelf. Bij elk nieuw installatietoken legt het dashboard de verleende rechten vast
  (`github_apps.permissions`); ontbreekt er een, dan toont Koppelingen → GitHub welke en voor wat, met twee knoppen naar
  GitHub (rechten aanvullen bij de app, accepteren bij de installatie) en "Opnieuw controleren" (haalt een nieuw token
  op in de queue). Geen script of ssh.
- **Gedeeltelijk werken**: een onderdeel zonder recht (403) wordt als "geen toegang" gemarkeerd, de rest komt gewoon
  door. Elke andere fout laat de vorige gegevens staan en bewaart alleen de foutcode. Wordt het project aan een andere
  repo gekoppeld, dan worden oude gegevens niet getoond.
- **Schermen**: badges (CI, open PR's, live versie) op de projectkaart, uit één lijstverzoek; een blok "Activiteit op
  GitHub" in het zijpaneel. Links alleen naar `https://github.com/`. `ProjectResource` blijft ongewijzigd.

## Gevolgen

- Daniël moet de nieuwe rechten één keer accepteren op GitHub (via Koppelingen); tot dan tonen kaarten alleen wat wel
  mag.
- De gegevens lopen hooguit 10 minuten achter.
- Open PR's worden tot 100 geteld (één pagina); meer toont het scherm als "100+".

## Aanvulling 2026-12-09: versie zonder releases

Niet elk project maakt GitHub-releases: sommige verhogen alleen een versie in een bestand op de default branch (een Home
Assistant-add-on in `config.yaml`, een app in `package.json`). Zonder release leest `GithubVersionFile` daarom de versie
uit zo'n manifest: hoogstens drie mappen diep, zonder `node_modules`, `vendor`, tests en docs; `config.yaml` eerst (dat is
de versie die gebruikers krijgen), daarna `package.json`, `composer.json` en `pyproject.toml`, ondiepste eerst, hoogstens
vier bestanden gelezen. `0.0.0` telt als plaatshouder. Tijd en "commits erna" komen van de laatste commit die het bestand
wijzigde. Het scherm noemt het "versie" in plaats van "release" en linkt naar het bestand. Geen migratie: dezelfde
kolommen als een release. Kost per project per ronde enkele extra verzoeken (boom, bestanden, één commit, compare).

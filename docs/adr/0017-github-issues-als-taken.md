# ADR 0017: GitHub-issues als taken (P1d)

- Status: geaccepteerd (wens Daniël 2026-12-06; uitwerking gekozen door Claude bij afwezigheid Daniël, herzienbaar)
- Datum: 2026-12-06

## Context

Daniël wil aan een project een GitHub-repository koppelen. Issues uit die repository moeten vanzelf taken worden,
en als een PR het issue oplost, moet de taak meegaan. Het dashboard staat achter Cloudflare Access (ADR 0013) en de
app-container heeft geen internet.

## Besluit

- **Pull in plaats van webhook.** Een webhook vraagt een publiek pad langs Cloudflare Access en een gedeeld geheim.
  Pullen vraagt alleen uitgaand verkeer naar `api.github.com`, dat de queue al heeft. Vertraging van
  maximaal 5 minuten is voor een persoonlijk dashboard prima.
- Kolommen op `projects` (migratie 0010): `github_repo` (`eigenaar/naam`, regex in FormRequest én CHECK),
  `github_synced_at` (laatste geslaagde run, basis voor `since`), `github_sync_attempted_at` (elke run, ook een
  mislukte; daarop wacht "Nu synchroniseren") en `github_sync_error` (korte code; de SPA toont de Nederlandse tekst).
- Code: het domein `Github` bevat alleen de API-client (`GithubIssueClient`, foutcodes) en weet niets van projecten.
  Taken en de sync (`GithubIssueSync`, job, command, endpoint) horen bij het domein `Project`, dat de client als
  service gebruikt (backend/CLAUDE.md: geen models over domeingrenzen).
- `github:sync` draait elke 5 minuten in de scheduler en zet per actief project met een repository een job op de
  queue; alleen de queue-worker praat met GitHub. De knop
  "Nu synchroniseren" (`POST /api/projects/{id}/github-sync`, 6 per minuut) zet een unieke job op de queue; de SPA
  herlaadt het project tot de synchronisatietijd of de fout verandert.
- Eén verzoek per project per run: `GET /repos/{repo}/issues?state=all&since=<vorige run − 5 min>`, maximaal 10 pagina's
  van 100. Pull requests (veld `pull_request`) worden overgeslagen. Elk antwoord wordt gevalideerd. Is de paginalimiet
  bereikt, dan hervat de volgende run bij de laatst gelezen wijziging, zodat er niets stil wegvalt.
- Op de takenlimiet (500) worden bestaande issuetaken nog wel bijgewerkt; nieuwe issues komen binnen zodra er ruimte is
  (code `task_limit`, venster schuift niet op).
- GitHub is de bron voor issuetaken: open issue = open taak, gesloten (ook via een PR met "closes #12") = afgerond,
  heropend = weer open, de titel volgt. In de app zijn issuetaken alleen-lezen (alleen de volgorde is van ons);
  taken die je in de app maakt, raakt de sync nooit. Er wordt niets naar GitHub geschreven.
- Een andere of geen repository koppelen verwijdert de issuetaken van de oude repository en zet een nieuwe sync klaar
  (sinds ADR 0089: taken waar hier aan gewerkt is, blijven als gewone taak staan).
  Wissel en sync nemen dezelfde rijlock op het project; een sync die de oude repository ophaalde, schrijft dan niets.
- Token: fine-grained PAT met alleen **Issues: read** en **Metadata: read** op de gewenste repository's, als geheim
  `GITHUB_TOKEN_FILE` alleen in de queue-container (het entrypoint zet `GITHUB_TOKEN`). Leeg = sync uit: de job slaat
  de code `no_token` op het project op (zichtbaar in het paneel) en logt niets.
- Fouten: per mislukte run één waarschuwing in de log en de code op het project (zichtbaar in het paneel). Geen
  mislukte job, dus geen alarm via de bewaking (ADR 0010). Een ongeldige token of onbekende repository blijft zichtbaar
  tot hij is opgelost.

## Gevolgen

- Handwerk Daniël: token aanmaken en als `secrets/github_token` op de server zetten (afvinklijst in `ops/README.md`).
- Een PR telt niet als taak; alleen het gesloten issue telt. Een issue dat naar een andere repository verhuist,
  blijft als laatste bekende taak staan.
- Gesloten telt als afgerond, ook bij `not_planned`: het werk is van tafel. Een eigen status ervoor komt pas als dat in de voortgang stoort.
- Alleen hoofdletters wijzigen in `github_repo` (GitHub is daar ongevoelig voor) telt niet als repowissel; issuetaken en volgorde blijven.
- Een verwijderd issue (zeldzaam, alleen door beheerders) blijft als taak staan; ontkoppelen en opnieuw koppelen ruimt op.
- Terugschrijven naar GitHub (taak afvinken sluit issue) vraagt schrijfrechten en komt pas als daar behoefte aan is.

## Aanvulling 2026-12-28 (audit B-045)

- Een issue van iemand die niet aan de repository werkt (`author_association` anders dan `OWNER`, `MEMBER` of
  `COLLABORATOR`, of afwezig) begint op "Wacht" in plaats van "Te doen". "Te doen" is voor een bouwer goedgekeurd werk, en op een
  openbare repository kan iedereen een issue openen. De eigenaar zet hem op "Te doen" als het gebouwd mag worden.
- Ook na heropenen, of als de titel verandert terwijl de taak op "Te doen" staat, gaat zo'n issue terug naar "Wacht": de
  schrijver kan de titel na het akkoord nog aanpassen.
- Issues van de eigenaar en medewerkers, en tickets van de statusmonitor, veranderen niet: die staan meteen op akkoord.

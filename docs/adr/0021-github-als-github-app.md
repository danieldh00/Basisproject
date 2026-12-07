# ADR 0021: GitHub koppelen als GitHub App

- Status: geaccepteerd (keuze Daniël 2026-12-07: "met GitHub inloggen, repo's kiezen, daar automatisch projecten van")
- Datum: 2026-12-07

## Context

De issue-sync (ADR 0017) leest met een fine-grained token dat als bestand op de server staat. Een token aanmaken,
via ssh neerzetten en de queue herstarten past niet bij de wens om koppelingen in het dashboard te regelen. Daniël wil
met GitHub inloggen, de repo's kiezen en daar automatisch projecten van krijgen.

Opties: een OAuth App (gebruikerstoken met scope `repo`: lezen én schrijven in alle repo's, ook privé, geen keuze per
repo) of een GitHub App (eigen app met alleen de rechten die nodig zijn, de eigenaar kiest bij de installatie welke
repo's).

## Besluit

- **GitHub App**, aangemaakt met de manifest-flow: het dashboard post een manifest naar GitHub, Daniël bevestigt met één
  klik, GitHub stuurt een eenmalige code terug die de queue omzet in app-id, private key, client-secret en
  webhook-secret. Niets wordt overgetypt; de geheimen gaan versleuteld (`encrypted`-cast, `APP_KEY`) in `github_apps`
  (één rij, migratie 0014) en nooit terug naar de browser.
- **Rechten**: alleen *Issues: read* en *Metadata: read*; geen webhook (de sync blijft elke 5 minuten pullen). Daniël
  kiest de repo's op GitHub bij de installatie en kan ze daar later wijzigen.
- **Tokens**: de queue tekent een JWT met de private key en haalt een installatietoken (één uur geldig) op. Dat token
  staat versleuteld in de cache tot 5 minuten voor het verloopt. Het fine-grained token uit het bestand blijft terugval
  als er geen installatie is. Met een installatie gebruikt de sync alleen nog het installatietoken: een project dat met
  de hand aan een repo buiten de installatie is gekoppeld krijgt dan `not_found` (de melding zegt dat de repo aan de
  installatie toegevoegd moet worden). Bewust geen stille terugval op het bestandstoken, zodat er één bron van toegang is.
  Een onleesbare cache-entry (bijv. na een nieuwe `APP_KEY`) telt als leeg: er wordt een nieuw token opgehaald.
- **Repo's worden projecten**: elke sync-ronde vraagt eerst de repo's van de installatie op. Een nieuwe repo wordt een
  project (bestaat er al een project met die repo, dan wordt dat gekoppeld); een hernoemde repo volgt mee; een project
  dat Daniël zelf weggooit komt niet terug (`github_repo_imports` onthoudt de repo-id). Een repo die uit de installatie
  verdwijnt laat het project staan; de sync meldt dan dat de repo niet leesbaar is.
- **Grenzen**: domein Github kent alleen GitHub (app, installatie, tokens); het domein Project luistert naar het event
  `GithubInstallationLinked` en importeert. Alle verkeer naar GitHub gaat via de queue (de app-container heeft geen
  uitgaand verkeer); het scherm volgt de stand via de cache (`pending`, `error`).
- **Terugkeer van GitHub**: de sessiecookie is `SameSite=strict` en komt niet mee op een navigatie vanaf github.com.
  GitHub stuurt daarom terug naar de SPA (`/koppelingen/github/aangemaakt` en `/geinstalleerd`), die code of
  installatie-id met de `state` via een gewoon XHR-verzoek aan de API geeft. De `state` is eenmalig, aan de sessie
  gebonden en wordt met `hash_equals` vergeleken.
- **Wachtwoordbevestiging** voor aanmaken en verwijderen (zelfde termijn als ADR 0020); alles in het auditlog zonder
  geheimen. Verwijderen wist de rij en zet het verwijderen van de installatie bij GitHub in de wachtrij (de private key
  gaat versleuteld mee in de job). De app zelf gooit Daniël weg via de instellingen op GitHub.
- **CSP**: `form-action` staat nu ook `https://github.com` toe, nodig voor de manifest-post. Verder niets.

## Gevolgen

- Geen ssh of herstart meer nodig voor GitHub; het token-bestand mag leeg blijven.
- Een app per installatie van het dashboard (de naam krijgt een willekeurig achtervoegsel, want app-namen zijn uniek op
  GitHub). Testomgeving en productie hebben elk hun eigen app.
- De app-container kan de private key ontsleutelen (zelfde afweging als ADR 0020). Sleutelrotatie van `APP_KEY` met
  `APP_PREVIOUS_KEYS`; zonder oude sleutel de koppeling verwijderen en opnieuw aanmaken.
- Terugrollen naar de vorige image: die kent `github_apps` niet en valt terug op het token-bestand. Projecten die de
  import maakte blijven gewone projecten.

# ADR 0019: MCP-koppeling met eigen OAuth

- Status: geaccepteerd (keuze Daniël 2026-12-07: "Eigen OAuth + smalle Access-bypass"; uitwerking door Claude)
- Datum: 2026-12-07
- Volgt op: ADR 0013 (vrijstelling voor machinepaden)

## Context

Daniël wil Claude (claude.ai, op zijn abonnement, zonder API-credits) projecten, taken en ideeën laten lezen en
bijwerken. Dat is de terugweg van de knop "Prompt genereren" (ADR 0016). Claude koppelt een remote MCP-server als
custom connector. Die connector praat vanaf de servers van Anthropic met de app en kan geen Cloudflare Access-login
doen. Voor de authenticatie volgt claude.ai de MCP-autorisatiespec: OAuth 2.1 met PKCE en dynamische
clientregistratie (RFC 7591), met metadata volgens RFC 9728 en RFC 8414.

## Besluit

- **De app is zelf de OAuth-server.** Laravel Passport via `laravel/mcp` (`Mcp::oauthRoutes`). Endpoint `/mcp`
  (Streamable HTTP, stateless) in een nieuw domein `Mcp`. Eén scope: `mcp:use`.
- **Smalle Access-bypass.** Alleen de machinepaden staan buiten Cloudflare Access en buiten de origin-controle
  (`RequireCloudflareAccess::EXEMPT`): `/mcp`, `/oauth/token`, `/oauth/register` en
  `/.well-known/oauth-protected-resource*` en `/.well-known/oauth-authorization-server*`. Toestemming geven
  (`/oauth/authorize`, `/api/oauth/pending`, het scherm `/koppelen`) blijft achter Access, eigen login en verplichte 2FA.
- **Toestemming via de SPA.** De sessiecookie is `SameSite=Strict`. Het eerste bezoek aan `/oauth/authorize` vanaf
  claude.ai heeft dus geen cookie. De app stuurt door naar `/koppelen/start?terug=…`. De router-guard regelt inloggen
  en 2FA en opent daarna de authorize-URL opnieuw als eigen paginalading. Passport stuurt door naar `/koppelen`. Dat
  scherm toont wie toegang vraagt. Toestaan en Weigeren zijn gewone HTML-formulieren naar `/oauth/authorize`, omdat
  het antwoord een redirect naar Claude is. Daarom staat in de CSP `form-action 'self' https://claude.ai https://claude.com`.
  Heeft een same-origin-bezoek nog steeds geen sessie, dan volgt een 401 in plaats van een redirect-lus.
  `terug` accepteert alleen `/oauth/authorize?…` (geen open redirect).
- **Registratie beperkt.** Dynamische registratie alleen voor redirect-URI's op `https://claude.ai/` en
  `https://claude.com/`. Limieten: 10 per uur per IP en 50 per dag in totaal. Clients zonder tokens en codes worden
  na een dag opgeruimd (`mcp:prune-clients`, dagelijks).
- **Tokens.** Access token 60 minuten, refresh token 30 dagen. Ingetrokken en verlopen tokens ruimt `passport:purge`
  dagelijks op. Wachtwoord wijzigen, elke 2FA-wijziging in de SPA (uit, nieuw geheim, bevestigd), `auth:revoke-sessions` en `auth:reset-2fa` trekken alle koppeltokens in. `/mcp`
  eist naast het token ook dat 2FA nog aan staat.
- **Sleutel.** Eén RSA-sleutel (4096) die de `app`-container bij de eerste start zelf aanmaakt in het
  storage-volume (`storage/oauth/private.key`, 0600, nooit overschreven). Het entrypoint zet hem om naar
  `PASSPORT_PRIVATE_KEY`; de publieke sleutel wordt in `config/passport.php` afgeleid. Een sleutel via
  `PASSPORT_PRIVATE_KEY(_FILE)` gaat voor. Zie "Wijziging 2026-12-07".
- **Tools met smalle scope.** Lezen: `list-projects`, `get-project`, `list-ideas` (en sinds ADR 0023 `activity-overview`). Schrijven: `add-task`,
  `set-task-done`, `create-project` (sinds 2026-12-07, zie onder), `update-project` (status, voortgang, beschrijving) en `create-idea`. Geen verwijderen,
  archiveren of omzetten. Taken uit GitHub-issues blijven alleen-lezen. Elke schrijfactie komt in het auditlog als
  `mcp.<actie>`, met de OAuth-client. Limiet: 60 aanroepen per minuut. Het domein `Mcp` gebruikt de services
  `ProjectWork` en `IdeaCapture`, nooit models van een ander domein. De controllers van de SPA gebruiken dezelfde services.
- **Tokentabellen.** De Passport-tabellen (`oauth_auth_codes`, `oauth_access_tokens`, `oauth_refresh_tokens`) hebben
  de string-id's van Passport (geen uuid). Ze staan als frameworktabellen in `DatabaseConventionsTest`.
  `oauth_clients` heeft wel een uuid. Migratie 0012; geen device-codetabel.
- **Routes buiten `/api`.** Een domein kan `routes/root.php` hebben. `bootstrap/app.php` laadt die zonder prefix. Alleen
  `Mcp` gebruikt dat.

## Alternatieven

- **Access Managed OAuth (bèta)**: Access zelf als OAuth-server voor de MCP-server. Afgewezen: bèta, en de app kan
  dan niet zelf per token intrekken en auditen.
- **Statisch token in de connector**: claude.ai ondersteunt dat niet voor custom connectors.

## Gevolgen

- Er is een tweede ingang naast Access. De verdediging zit dan in de app: OAuth met PKCE, korte tokens, 2FA-eis,
  beperkte registratie, rate limits en audit. Dreigingsmodel en ASVS zijn bijgewerkt.
- Handwerk Daniël: Bypass-applicatie in Cloudflare Access voor alleen de machinepaden, daarna de connector in
  claude.ai toevoegen (`ops/README.md`, "MCP-koppeling").
- Live artifacts (deel twee van P5) volgen later in een eigen ADR.

## Wijziging 2026-12-07: sleutel door de app, geen geheim op de host

Eerst maakte servertaak 0001/0002 een host-geheim `oauth_private_key`. Dat vroeg servertaak 0003, omdat de
auto-update (timer, 0002) de compose-wijziging niet meeneemt, en Daniël wil configuratie zonder scripts of ssh. Nu maakt
het entrypoint van de `app`-container de sleutel bij de eerste start zelf aan in het storage-volume. De auto-update pakt
dat op zonder handwerk.

- Blootstelling: het storage-volume is ook gekoppeld aan `queue` en `scheduler`. Die hebben al `app_key` en
  databasetoegang, en kunnen daarmee al een sessie maken. Met de sleutel erbij komt er geen nieuw vermogen bij.
- Back-up: het storage-volume valt buiten de back-up. Raakt de sleutel kwijt, dan maakt de app een nieuwe en moet de
  connector één keer opnieuw koppelen. Geen gegevensverlies.
- Roteren: `storage/oauth/private.key` verwijderen en `app` herstarten (alle koppelingen opnieuw).

## Wijziging 2026-12-07: projecten aanmaken

Daniël wil elke taak die hij vraagt als taak in het dashboard laten bijhouden, ook onder een project dat nog niet
bestaat. Daarom kan Claude nu ook een project aanmaken met `create-project`.

- Zelfde regels en gevolgen als de SPA: `ProjectWork::create` en `ProjectWork::createRules` worden door
  `StoreProjectController` en de tool gedeeld (met `github_repo` starten de issuesync en het ophalen van activiteit).
- Alleen de eigenaar: de tool is voor andere accounts verborgen (`shouldRegister`) en weigert ze ook bij aanroepen.
- Audit `mcp.project_created`. Verwijderen en archiveren blijven alleen in het dashboard.

## Wijziging 2026-12-09: projecten op naam

In de praktijk noemt iemand in een chat een project bij naam ("project AquaTech"); de tools eisten de code. `ProjectWork::resolve`
accepteert nu naast code (ook `PRJ3`) en id een naam: gelijk aan de projectnaam of de reponaam (zonder hoofdletters,
spaties en leestekens), anders het ene project waarvan de naam het bevat. Twee kandidaten geven "niet gevonden" met de
vraag om de code, zodat een vage naam nooit het verkeerde project kiest. Gearchiveerde projecten tellen op naam niet mee.
Voor leden en bouwers zoekt de naam alleen binnen hun gedeelde projecten (dus een project dat ze niet zien kan hun naam
niet dubbelzinnig maken of verraden), en "niet gevonden" bij de meldingentools noemt hun projecten.

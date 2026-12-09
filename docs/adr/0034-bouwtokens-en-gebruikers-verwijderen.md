# ADR 0034: Bouwtokens voor de AI-koppeling en gebruikers verwijderen

- Status: geaccepteerd (akkoord Daniël 2026-12-09)
- Datum: 2026-12-09
- Bouwt op: ADR 0019 (MCP-koppeling, OAuth), ADR 0026 (lid en bouwer), ADR 0028 (meldingen via MCP)

## Context

De eigen Claude van een bouwer (bijvoorbeeld een geplande taak in een ander project) moet meldingen oppakken via `/mcp`.
De OAuth-connector (ADR 0019) is gemaakt voor claude.ai in een browser: inloggen met wachtwoord en 2FA, toegangstokens
van een uur en een refreshtoken dat na 30 dagen niet-gebruiken vervalt. Een geplande taak kan dat niet. Werkte de
bouwer via de connector van de eigenaar, dan stond alles onder diens naam in het logboek. Daarnaast kon de eigenaar een
gebruiker alleen blokkeren, niet verwijderen.

## Besluit

**Bouwtokens**

- De eigenaar maakt onder Instellingen → Koppelingen → Bouwtokens een token aan voor een gebruiker met de rol bouwer
  (niet voor een lid of de eigenaar). Hoogstens 5 actieve tokens per bouwer. Aanmaken en intrekken vragen een recente
  wachtwoordbevestiging en komen in het logboek (`mcp.builder_token_created`, `mcp.builder_token_revoked`).
- Het token (`dhb_` + 48 tekens) wordt één keer getoond, met een kant-en-klaar blok voor `.mcp.json` (type `http`, url,
  header `Authorization: Bearer …`). In de database staat alleen de SHA-256 (uniek) en de laatste vier tekens.
- Zonder vervaldatum blijft het token geldig tot het wordt ingetrokken (wens Daniël: de koppeling mag niet vanzelf
  vervallen); een vervaldatum is optioneel. "Laatst gebruikt" wordt hoogstens eens per vijf minuten bijgewerkt.
- Op `/mcp` draait `AuthenticateBuilderToken` vóór `auth:api`. Een bearer met het voorvoegsel wordt daar opgezocht;
  ongeldig, ingetrokken of verlopen is meteen 401. Een geldig token zet de bouwer op de `api`-guard met een
  `BuilderAccessToken` (Passport-interface `ScopeAuthorizable`, alleen scope `mcp:use`). Daardoor werken `auth:api`,
  `CheckToken`, `RestrictMembers` en de rolfilter van de tools ongewijzigd: de bouwer ziet alleen de bouwertools en
  alleen zijn eigen projecten. Elke andere bearer gaat zoals voorheen naar Passport; de connector van de eigenaar
  verandert niet.
- Een token werkt alleen zolang het account een actieve bouwer is: rol gewijzigd, geblokkeerd of verwijderd is 401.
  Blokkeren, 2FA resetten en verwijderen trekken alle bouwtokens van het account in; deblokkeren brengt ze niet terug.
- Acties via een bouwtoken staan in het logboek onder de bouwer, met `client = builder-token:<id>`.
  "Kwam dit via Claude?" is in de code `currentAccessToken() !== null`, voor connector én bouwtoken.
- **Afwijking van 2FA verplicht (ADR 0009)**: een bouwer die alleen een token gebruikt heeft geen eigen TOTP. Het token
  is een geheim dat de eigenaar na wachtwoord en 2FA heeft aangemaakt, het werkt alleen op `/mcp` en alleen met de
  rechten van de bouwer. `RequireConfirmedTwoFactor` laat daarom alleen op route `mcp` een bouwtoken door; de
  SPA-routes blijven 2FA eisen.
- Sanctum kijkt niet meer naar bearer tokens (`Sanctum::getAccessTokenFromRequestUsing`): de SPA gebruikt alleen
  cookies en er is geen tabel `personal_access_tokens`. Een token dat naar `/api` gaat geeft nu 401 in plaats van 500.

**Gebruikers verwijderen**

- `DELETE /api/users/{id}` (alleen eigenaar, wachtwoordbevestiging): het account wordt niet uit de database gehaald,
  zodat meldingen, reacties en het logboek de naam houden (die verwijzingen zouden anders `null` worden). In plaats
  daarvan: `deleted_at` en `blocked_at` gezet, e-mailadres vervangen door een onbruikbaar adres (het echte adres is
  weer vrij), wachtwoord vervangen, 2FA gewist, projecten, sessies, OAuth-grants, bouwtokens en een open uitnodiging weg.
  Logboek `team.user_deleted` met de aantallen. Een verwijderd account staat niet meer in de lijst en is voor elke
  actie een 404; het kan nooit meer inloggen.
- De eigenaar kan zichzelf niet verwijderen: de route vindt het eigenaarsaccount niet, en de database weigert het met een
  check (`role <> 'owner' OR deleted_at IS NULL`). Tijdelijk uitzetten blijft "Blokkeren".
- Migratie 0021 is alleen toevoegend: tabel `builder_tokens` en kolom `users.deleted_at`.

## Gevolgen en risico

- Een uitgelekt bouwtoken geeft toegang tot de meldingen van de projecten van die bouwer, tot het wordt ingetrokken.
  Daarom: alleen de hash in de database, één keer tonen, korte lijst met "laatst gebruikt", intrekken met één klik en
  automatisch intrekken bij blokkeren of verwijderen. Het voorvoegsel `dhb_` maakt een gelekt token herkenbaar voor
  secret scanning.
- Een bouwer zonder tokens of koppeling kan niets: alleen een token of de connector met eigen login geeft toegang.
- Terugrollen voorbij deze release: oude code kent `deleted_at` niet, maar verwijderde accounts zijn ook geblokkeerd
  en dat respecteert de vorige release. Bouwtokens werken dan niet meer (de oude code geeft ze aan Passport: 401).

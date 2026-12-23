# ADR 0020: Koppelingstokens in de app

- Status: geaccepteerd (wens Daniël 2026-12-07: geen scripts of ssh meer voor koppelingen)
- Datum: 2026-12-07

## Context

Het token van een externe bron (ADR 0018) staat tot nu toe als bestand op de server
(`secrets/external_sources/<geheimnaam>/`), alleen leesbaar voor de queue. Een bron koppelen of een token vervangen
vraagt daardoor ssh en een commando. Daniël wil dat in het dashboard zelf doen: invullen, vervangen, testen en
verwijderen, zonder herstart.

## Besluit

- **Opslag in de database, versleuteld**: tabel `external_source_credentials`, één rij per bron (cascade met de bron).
  Token en het Cloudflare Access-servicetoken staan er met Laravels `encrypted`-cast (AES-256 met `APP_KEY`). Daarnaast
  alleen `token_hint` (laatste vier tekens) en het tijdstip, voor de weergave "ingesteld op …, eindigt op …abcd".
- **Nooit terug naar de browser**: de API geeft alleen `credentials.stored`, `hint`, `access` (wel/niet ingesteld) en
  `updated_at`. Het auditlog krijgt bron, vervangen ja/nee en Access ja/nee, nooit de waarde.
- **Wijzigen alleen na wachtwoordbevestiging**: `PUT`/`DELETE /api/external-sources/{id}/credentials` achter
  `password.confirm` (zelfde termijn als de 2FA-instellingen, `auth.password_timeout`) plus een eigen limiet van 10 per
  minuut. Ingelogd met 2FA en achter Access blijft daarnaast gelden.
- **Testen = synchroniseren**: opslaan zet direct een synchronisatie in de wachtrij; de uitkomst verschijnt als status van
  de bron. De knop "Verbinding testen" doet hetzelfde. Er komt geen aparte testroute: de app-container heeft geen
  uitgaand verkeer, de queue wel.
- **Bestand blijft terugval** (een ander adres of bestand vraagt sinds ADR 0089 een wachtwoordbevestiging): zonder token in de app leest de queue het bestand zoals in ADR 0018. Het token in de app
  gaat voor. `secret_ref` is daarom niet meer verplicht (migratie 0013 maakt de kolom nullable; alleen uitbreiden).

## Gevolgen

- Terugrollen: het schema blijft leesbaar voor de vorige image, maar een bron zonder `secret_ref` (alleen een token
  in de app) breekt die image hard: de sync-job faalt met een `TypeError` zonder status, en het Bronnen-scherm keurt
  de hele lijst af (Zod verwacht daar een tekst). Geef zulke bronnen dus vóór een terugrol een geheimnaam met bestand,
  of verwijder ze.
- De app-container kan het token nu ontsleutelen (hij heeft `APP_KEY`), waar eerder alleen de queue het bestand kon
  lezen. De app doet geen uitgaande verzoeken en de waarde verlaat de database alleen in de queue. Wie `APP_KEY` en een
  databasedump heeft, heeft ook de tokens: back-ups zijn versleuteld en `APP_KEY` staat los daarvan (sleutelbeleid).
- **Sleutelrotatie**: een nieuwe `APP_KEY` met de oude in `APP_PREVIOUS_KEYS` blijft de tokens lezen; opnieuw opslaan
  versleutelt ze met de nieuwe sleutel. Zonder de oude sleutel moeten de tokens opnieuw worden ingevuld.
- De GitHub-koppeling volgt in een eigen besluit (GitHub App), niet via deze tabel.

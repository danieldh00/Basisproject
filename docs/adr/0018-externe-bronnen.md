# ADR 0018: Externe bronnen

- Status: geaccepteerd (wens Daniël 2026-12-06; uitwerking gekozen door Claude, herzienbaar)
- Datum: 2026-12-06

## Context

Daniël wil gegevens van zijn andere apps in het dashboard inzien en beheren. Er komen meerdere bronnen, elk met eigen
collecties die in de loop van de tijd groeien. Die apps hebben niet allemaal een database die het dashboard kan lezen,
en het dashboard mag geen code per bron nodig hebben. De app-container heeft geen uitgaand verkeer; alleen de queue heeft
dat.

## Besluit

- **Eén generiek contract per bron**: een zelfbeschrijvende admin-API onder `/api/admin/v1` met `GET /meta` (collecties,
  velden, rechten, `contractVersion`), lijsten met `since` + `cursor` inclusief tombstones, **oplopend gesorteerd op
  `changedAt` (servertijd), of op `updatedAt` als de bron geen `changedAt` geeft** (de sync-cursor rekent daarop), schrijven met `If-Match`
  (412 bij een oudere versie, 428 zonder) en een `X-Request-Id` per schrijfactie. Schermen volgen volledig uit `/meta`.
- **Versiebeleid**: een minor-versie voegt velden of collecties toe en blijft werken; een andere major (nu alleen 1)
  wordt geweigerd met `unsupported_contract`. Een onbekend veldtype wordt getoond maar is alleen-lezen.
- **Pull, geen webhook**: `external-sources:sync` zet elke 5 minuten per actieve bron een unieke job op de queue; de knop
  "Nu synchroniseren" doet hetzelfde voor één bron. De job leest `/meta`, daarna per collectie incrementeel vanaf de laatste
  versie (maximaal 20 pagina's per run; de volgende run hervat). Geeft een item `changedAt` (servertijd van de bron), dan
  volgt de cursor die en niet `version`: apparaten die offline synchroniseren kunnen een verkeerde klok hebben. Een record met een hogere versie overschrijft nooit een
  nieuwere; een tombstone markeert het record als verwijderd.
- **Spiegel in PostgreSQL** (migratie 0011): `external_sources`, `external_collections` (meta per collectie),
  `external_records` (data als jsonb) en `external_changes` (wachtrij van schrijfacties). Het dashboard leest altijd uit de
  spiegel; de bron hoeft niet bereikbaar te zijn om te lezen.
- **Schrijven via de queue**: een wijziging wordt gevalideerd tegen de meta, als `pending` vastgelegd (één open wijziging
  per record) en door een job verstuurd met `If-Match`. Uitkomst: `done` (spiegel bijgewerkt), `conflict` (412: de spiegel
  krijgt de actuele versie, Daniël beslist opnieuw) of `failed` (met de melding van de bron). Elke stap komt in de audit
  met het request-id. Mislukken wordt opgeslagen, de job zelf faalt niet (geen vals alarm via failed_jobs).
  Een update bewaart alleen de velden die Daniël wijzigde; bij verzenden komen die over de nieuwste spiegel, zodat
  opnieuw proberen na een conflict geen nieuwere velden van de andere kant terugdraait.
  De spiegel bepaalt welke versie nieuwer is op `changedAt` van de bron (kolom `remote_order`), niet op `version`: die is
  een klok van een apparaat en dient alleen als `If-Match`.
- **Isolatie per bron** (meerdere bronnen verwacht): eigen geheimenmap `secrets/external_sources/<geheimnaam>/` met `token`
  en optioneel `cf_access_client_id`/`cf_access_client_secret`, alleen in `queue` en bij elk verzoek gelezen; eigen job
  (uniek per bron), eigen foutstatus en eigen spiegel. Een fout in één collectie stopt de andere collecties niet, en een
  falende bron raakt geen andere bron. Het menu toont bronnen als lijst, zodat het meegroeit met het aantal.
- **Veiligheid**: alleen https (http alleen met `EXTERNAL_SOURCES_ALLOW_HTTP` voor tests), geen inloggegevens, query of
  fragment in het adres, geen redirects, time-outs en een maximum per antwoord. Alleen de eigenaar beheert bronnen, dus
  het risico van een adres naar het interne netwerk is aanvaard (zelfde persoon als de serverbeheerder). Antwoorden worden
  gevalideerd en gefilterd op de velden uit de meta.
- Een ander adres voor een bestaande bron wist de spiegel en synchroniseert opnieuw (andere bron, andere id's).

## Gevolgen

- Een nieuwe bron is configuratie (adres, geheimnaam, geheimen op de server), geen code.
- De bron moet het contract implementeren; afwijkingen horen in het contract, niet in het dashboard.
- Vertraging tot 5 minuten voor wijzigingen aan de kant van de bron.
- Geen live doorschrijven als de queue stilstaat; wijzigingen blijven dan `pending` en worden als "vast" getoond na 10 minuten.
- Een `create` is niet idempotent: valt de bron weg (time-out of 5xx) nadat ze het record al heeft aangemaakt, dan maakt
  een handmatige retry een tweede record. Bewust buiten contract v1 (de eerste bron kent geen idempotency-sleutel); het
  dubbele record is na de volgende sync zichtbaar en te verwijderen. Een `Idempotency-Key` kan in een minor-versie erbij.

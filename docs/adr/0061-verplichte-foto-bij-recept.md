# ADR 0061: Verplichte foto bij een recept, opgehaald via de wachtrij

- Status: geaccepteerd (Daniël 2026-12-19: "de mcp koppeling die hem aanmaakt een foto van internet van het gerecht meestuurt" en "Moet verplicht meegestuurd worden")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0054 (receptentracker), ADR 0040 (afbeeldingen bij meldingen)

## Besluit

- `create-recipe` eist `image_url` (https-adres van een echte foto van het gerecht); `update-recipe` mag het wijzigen.
  De skill `recept-maken` zegt dat Claude zelf een foto zoekt.
- **De server haalt de foto op in een wachtrijtaak** (`FetchRecipeImageJob`), niet in het verzoek zelf: de app-container
  heeft geen uitgaand verkeer, de queue-worker wel. Twee pogingen, wachttijd 60 s.
- **SSRF-bescherming** (`RecipeImageFetcher`, `PublicHost`): alleen https op poort 443, geen userinfo, DNS-resultaat
  moet volledig publiek zijn (geen privé-, loopback-, link-local- of gereserveerde reeksen, ook IPv6), het geresolvede
  IP wordt vastgezet (`CURLOPT_RESOLVE`), maximaal 3 redirects die elk opnieuw gecontroleerd worden, download afgekapt op
  5 MB, time-outs 5/20 s.
- **Hercodering** via `ReportImage` (PNG/JPEG/WebP, max 8000 px en 16 MP, metadata weg). Alleen de schone kopie wordt
  bewaard, in tabel `recipe_images` (base64, net als meldingschermafbeeldingen). Migratie 0038.
- **Uitleveren**: `GET /api/recipes/{recipe}/image` met `nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`.
  De API toont `has_image` (lijst) en `image.status` (`ready`, `pending`, `failed`, `none`) met de foutcode.
- Een mislukte download zet `image_error`; het recept blijft bruikbaar zonder foto. Een nieuwe `image_url` bij een update
  vervangt de foto; een verouderde taak doet niets.

## Aanvulling 2026-12-19: een recept blijft nooit eeuwig "pending"

Na de eerste deploy bleven 15 recepten op `image.status = pending` staan zonder fout. De oorzaak is vanuit de code niet
met zekerheid aan te wijzen; wel was er een gat: alleen een `ConnectionException` zette `image_error`, elke andere
uitzondering liet het recept op `pending`. Besluit:

- `FetchRecipeImageJob::failed()` zet bij elke uitzondering een `image_error` (`download` bij een verbindingsfout,
  anders `job:<klassenaam>`) en logt een waarschuwing. `get-recipe` toont dus altijd waarom het niet lukte.
- Een tijdslimiet van 45 s op de taak (onder de 60 s van de worker) en een tweede kopie van de taak doet niets als de foto
  er al staat.
- **Vangnet:** `recipes:fetch-images` draait elke 5 minuten (scheduler) en zet de download opnieuw klaar voor elk niet
  gearchiveerd recept met een link, zonder opgeslagen foto voor die link en zonder fout. De taak is uniek per recept en
  link (`ShouldBeUnique`, 15 minuten), dus dit stapelt niet op. Een deploy of herstart van de worker verliest zo geen foto's.

## Aanvulling 2026-12-19 (2): oorzaak gevonden, foutmelding zichtbaar

- **Oorzaak van `job:InvalidArgumentException`:** Guzzle 8 weigert `CURLOPT_NOPROGRESS` en `CURLOPT_PROGRESSFUNCTION` in de
  `curl`-optie van een verzoek (die zijn gereserveerd voor Guzzle's eigen `progress`-optie). De fetcher gebruikte ze voor
  de groottelimiet, dus elk verzoek stopte met een `InvalidArgumentException` voordat er iets gedownload werd. Niet
  WebP/AVIF en niet het adres. Tests gebruikten `Http::fake` en raakten Guzzle niet. Nu: Guzzle's `progress`-optie
  (geeft `true` terug boven 5 MB, resultaat `too_large`); `CURLOPT_RESOLVE` blijft (staat op Guzzle's lijst), IPv6 met
  haakjes.
- **"Pending" na een nieuwe link** was de wachttijd van de eerste herpoging (60 s), geen stilstaande worker: de
  queue-container draait `queue:work` doorlopend (`restart: unless-stopped`, `--max-time=3600` laat hem elk uur
  herstarten) en wordt bij elke deploy opnieuw gemaakt. Een onverwachte fout wordt nu direct vastgelegd, niet pas na de
  herpoging; alleen een verbindingsfout wordt herhaald.
- `image_error` is verbreed naar 300 tekens (migratie 0040) en bevat `job:<klasse>: <bericht>` met links vervangen door
  `<url>` en regeleinden weg. Dezelfde migratie wist de `job:`-fouten van de bestaande recepten eenmalig, zodat de sweep
  (`recipes:fetch-images`) ze opnieuw klaarzet.

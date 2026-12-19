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

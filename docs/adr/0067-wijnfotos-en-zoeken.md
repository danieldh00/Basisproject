# ADR 0067: Flesfoto's bij wijnen en een knop om online te zoeken

- Status: geaccepteerd (Daniël 2026-12-20: foto's van de flessen via een gewone zoekopdracht, niet via een moeilijke site; knop om online te zoeken)
- Datum: 2026-12-20
- Bouwt voort op: ADR 0066 (wijnkelder), ADR 0061 (receptfoto's)

## Besluit

- **Flesfoto per wijn, zoals de receptfoto (ADR 0061).** Migratie 0042: `wines.image_url`, `wines.image_error` en tabel
  `wine_images` (schone, opnieuw gecodeerde kopie als base64). Claude stuurt een https-link via `create-wine` of
  `update-wine` (`image_url`); de queue-worker (`FetchWineImageJob`) downloadt hem. De download hergebruikt
  `RecipeImageFetcher` (alleen https, publieke adressen, redirects opnieuw gecontroleerd, groottegrens, hercodering). Het is een
  stateless dienst zonder recept-data, dus geen kopie. Een fout komt als `image_error` terug in `get-wine`; `wines:fetch-images`
  zet een wachtende download elke vijf minuten opnieuw klaar.
- **Bron van de foto.** Claude zoekt met een gewone web- of afbeeldingszoekopdracht naar een losse flesfoto op een bekende
  winkel- of producentensite of Wikimedia Commons, niet op Vivino of obscure sites: Daniël herkent een wijn vaak niet op naam
  maar wel op het plaatje. Staat vastgelegd in de toolbeschrijving en de skill `wijn-toevoegen`.
- **Zichtbaar.** `GET /api/wines/{wine}/image` (alleen eigenaar, CSP-sandbox, nosniff); `image.status` (none, pending, ready,
  failed) in de wijn-JSON. De app toont een miniatuur in de lijst en een foto bovenaan de wijn.
- **Zoeken en kopiëren.** Wijn en recept krijgen een knop "Zoek online" (Google-zoekopdracht in een nieuw tabblad,
  met naam, jaargang, producent of "recept"). Koppen in de app zijn nu selecteerbaar (`user-select: text` op `h1` en
  `.copyable`), zodat je een titel kunt kopiëren.

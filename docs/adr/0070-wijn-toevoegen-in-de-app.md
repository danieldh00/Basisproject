# ADR 0070: Wijn toevoegen in de app met een foto

- Status: geaccepteerd (Daniël 2026-12-20: "ik wil ook handmatig wijn toe kunnen voegen met een foto van mijn telefoon")
- Datum: 2026-12-20
- Bouwt voort op: ADR 0066 (wijnkelder), ADR 0067 (flesfoto's), ADR 0064 (receptwizard), ADR 0069 (privé per account)

## Besluit

- **Eén scherm, geen wizard.** `/wijn/nieuw` ("+ Wijn toevoegen" op de wijnkelder): foto (camera of fotobibliotheek), naam en soort
  verplicht, producent, jaargang, aantal flessen en prijs per fles optioneel. Daarna opent de wijn. Het smaakprofiel blijft werk
  van Claude: de app zegt dat je Claude kunt vragen het op te zoeken.
- **`POST /api/wines`** hergebruikt `WineInput::rules(true)` en `WineWriter::create`, zoals `POST /api/recipes`. De foto komt als `image`
  (base64; de telefoon verkleint naar 1600 px, de server decodeert en codeert opnieuw met `ReportImage`) en wordt direct bewaard in
  `wine_images` onder een `upload:<uuid>`-bron, of als `image_url` (https-link, dan downloadt de queue-worker). Allebei samen mag niet. Geen
  migratie.
- **Foto bij een bestaande wijn.** `POST /api/wines/{wine}/photo` (`image`) voegt een foto toe of vervangt hem; knop "Foto toevoegen" of "Andere foto" op het wijnscherm.
- **Rechten.** Zoals de andere wijnroutes: eigenaar en receptenaccount (`wines.store` in de lijst van het receptenaccount), nooit
  leden. De wijn hoort bij het account dat hem toevoegt (ADR 0069).

# ADR 0066: Wijnkelder met wijn-spijscombinaties en smaakprofiel

- Status: geaccepteerd (Daniël 2026-12-19: matching via smaakprofielen door Claude, opties A en B uit de mockup, oordeel in gewone woorden)
- Datum: 2026-12-20
- Bouwt voort op: ADR 0054 (receptentracker), ADR 0053 (telefoon-app), ADR 0028 (MCP)

## Besluit

- **Nieuw domein `Wine`** (`backend/app/Domains/Wine`), migratie 0041: tabel `wines` (uuid, `timestamptz`, prijs in centen) en een nullable
  kolom `recipes.pairing` (jsonb). Alleen uitbreiden, geen bestaande data geraakt.
- **Claude schrijft, de app leest.** Wijnen komen binnen via MCP (`create-wine`, `update-wine`, `set-wine-verdict`, plus
  `list-wines`, `get-wine`, `suggest-wines`, `suggest-recipes`, `get-taste-profile`). Zo kost een etiket herkennen of een
  Vivino-export (`cellar.csv`) inlezen geen API-credits: de foto of het bestand gaat via de Claude-app. De app heeft geen
  formulier voor een nieuwe wijn; wel "Fles openen" en het oordeel.
- **Smaakprofiel door Claude.** Zes kenmerken van 1 tot 5 (volheid, frisheid, stroefheid, zoetheid, hout, fruit), plus
  aroma's, druiven, drinkvenster en prijs, met bronlinks. Wat Claude schat in plaats van vond staat in `estimated` en de app
  toont "geschat". De skill `wijn-toevoegen` legt vast dat een kenmerk wordt weggelaten als het niet te vinden is.
- **Matching zonder model.** Een recept krijgt een `pairing` (rijkheid, zuur, pit, zoet, soort eten). `WineMatcher` weegt volheid
  (30), frisheid (20), stroefheid (15), zoetheid (15) en soort wijn (20) met vaste, uitlegbare regels; onbekende kenmerken
  tellen niet mee. Uitkomst: score 0 tot 100 plus welke kenmerken passen of botsen, vertaald naar gewone woorden in de app.
  Wijnen zonder profiel en recepten zonder `pairing` worden overgeslagen en geteld (`skipped`).
- **Oordeel in drie woorden.** De eigenaar geeft alleen lekker, gaat wel of niet lekker (optioneel "zou ik weer kopen" en
  gewone woorden als fruitig of zacht). Hij hoeft geen wijnwoorden te kennen.
- **Mijn smaak.** `TasteProfile` middelt de kenmerken van lekkere en niet-lekkere wijnen, telt druiven, streken, aroma's en
  prijs, en geeft een lijst "opnieuw kopen" en "laten staan". Onder 3 beoordeelde wijnen is er geen profiel, onder 8
  "voorlopig". De zinnen ("Je houdt van lichte wijnen en…") maakt de app uit die cijfers. Een kenmerk komt alleen in de
  zinnen als de lekkere wijnen het eens zijn (spreiding hoogstens 0,9). Het scherm werkt zonder bereik via de bestaande
  service worker.
- **Rechten.** Alleen de eigenaar (niet in `RestrictMembers::ALLOWED` of `RECIPES_ALLOWED`); de schermen vallen onder het
  onderdeel Recepten van de app, dus geen nieuw onderdeel in de rechtenlijst.
- **Niet gedaan:** een foto van de fles in de app zelf herkennen (beeld-API), een flesfoto bewaren, wijn handmatig
  toevoegen of bewerken in de app, de Vandaag-kaart (optie C), een uploadknop voor `cellar.csv`.

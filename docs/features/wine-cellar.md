# Wine cellar

Wines in a cellar with a taste profile that Claude fills in from the internet, bottles that count down when opened, the owner's own verdict per wine (liked, ok, disliked), a "Mijn smaak" screen that builds his taste in plain words from those verdicts, and wine-with-meal matching in both directions (a wine for a recipe, recipes for a wine).

Where: `backend/app/Domains/Wine`, `backend/app/Domains/Mcp/Tools/Wines`, `backend/resources/mcp-skills/wijn-toevoegen`, `frontend/src/pwa/views/Wine*.vue`, `frontend/src/pwa/wine`
ADR: 0066

Wines are written over MCP only (`create-wine`, `update-wine`, `set-wine-verdict`); the phone app reads them, opens a bottle (`POST /api/wines/{wine}/open`) and saves the verdict (`POST /api/wines/{wine}/verdict`). Recipes get a `pairing` (richness, acidity, spice, sweetness, main kind of food) through `update-recipe`; `WineMatcher` scores a wine against it with plain rules, no model call. The screens live under the recipes part of the app (owner only).

Bottle photo (ADR 0067): `create-wine`/`update-wine` take `image_url` (https, plain bottle photo from an ordinary web search, not Vivino). The queue worker downloads it with `RecipeImageFetcher` into `wine_images`; `get-wine` shows `image.status`. Served at `GET /api/wines/{wine}/image`. Wine and recipe screens have a "Zoek online" button (web search) and selectable titles.

Estimated value: the cellar screen shows price per bottle (`price_cents`, typical shop price filled by Claude, marked "geschat" when estimated) times bottles; wines without a price are counted apart. Frontend only (`cellarValue`).

Taste quiz (ADR 0068): eight everyday food and drink questions (`TasteQuiz`, fixed rules, no model) give a starting profile (`quiz` in `GET /api/wines/taste` and `get-taste-profile`). Answers are saved per user (`wine_quiz`, `GET`/`PUT /api/wines/quiz`, owner only); screen `/wijn/quiz`. The bottom-bar part "Recepten" is now labelled "Keuken".

Add by hand (ADR 0070): `POST /api/wines` (same rules and writer as `create-wine`) with an optional uploaded photo (`image`, base64, re-encoded by `ReportImage`, stored in `wine_images`) or `image_url`; screen `/wijn/nieuw` ("+ Wijn toevoegen") in the app. Claude fills in the taste profile later.

Photo on an existing wine (ADR 0070): `POST /api/wines/{wine}/photo` (`image`, base64, re-encoded by `ReportImage`) adds or replaces the photo; button "Foto toevoegen" / "Andere foto" on the wine screen.

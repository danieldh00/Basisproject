# Lijstjes

Boodschappenlijst en andere lijstjes in de telefoon-app en op de pc: items toevoegen en afvinken (ook zonder bereik), winkels per lijst, sjablonen, suggesties tijdens het typen, delen per lijst en "Naar lijstje" vanuit een recept.

Where: `backend/app/Domains/Lists` (`ListSync`, `ListWriter`, `ListSnapshot`, `AddIngredients`, `ProductMatcher`, `ListImporter`)
Frontend: `frontend/src/pwa/lists` (wachtrij `store.ts`, `project.ts`), schermen `frontend/src/pwa/views/List*View.vue`, tab Lijstjes in `/pwa`; op de pc `/lijstjes` (`frontend/src/views/ListsView.vue`, toont dezelfde schermen in een paneel)
ADR: 0073, 0075

- `GET /api/lists/content` geeft alles in één antwoord; `POST /api/lists/sync` is de offline wachtrij (mutaties met eigen uuid, idempotent, veldniveau).
- Winkels, sjablonen, instellingen en delen: `/api/lists/{list}/stores|templates|settings|members` (online, antwoord = nieuwe snapshot).
- `POST /api/lists/{list}/ingredients` zet receptingrediënten op een lijst ("Naam (hoeveelheid)", ontdubbelen, heropenen, winkel via product of standaard).
- Import uit de Home Assistant-add-on: in de app onder Instellingen → Koppelingen → Boodschappenlijst, knop "Importeren uit de lijstenapp" (`POST /api/shopping-list/import`: de queue-worker haalt `GET /api/integration/v1/export` op bij de add-on, vanaf add-on 0.15.0; of een exportbestand via `POST /api/lists/import`; alleen eigenaar); of `php artisan lists:import export.json` (herhaalbaar, `--replace`).
- Rechten: de eigenaar ziet alles; anderen zien hun eigen en met hen gedeelde lijsten (`ListAccess`). "Al mijn lijstjes delen met" (instellingen van een lijstje, `PUT /api/lists/sharing`, `DefaultSharing`) deelt alle bestaande en nieuwe lijsten van de eigenaar met gekozen mensen. Onderdeel `lists` van de app.
- Telefoon-app: de weergave is `project(basiskopie, wachtrij)`; een wijziging staat direct op het scherm, ook offline (localStorage `lijstjes:base`/`lijstjes:queue`), elke 15 s en bij focus een sync. Een update van de app wordt alleen toegepast als de app verborgen is (nooit zichtbaar herladen). Een push met tag `list-*` ververst de offline kopie.

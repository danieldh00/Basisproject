# Lijstjes

Boodschappenlijst en andere lijstjes in de telefoon-app: items toevoegen en afvinken (ook zonder bereik), winkels per lijst, sjablonen, suggesties tijdens het typen, delen per lijst en "Naar lijstje" vanuit een recept.

Where: `backend/app/Domains/Lists` (`ListSync`, `ListWriter`, `ListSnapshot`, `AddIngredients`, `ProductMatcher`, `ListImporter`)
ADR: 0073

- `GET /api/lists/content` geeft alles in één antwoord; `POST /api/lists/sync` is de offline wachtrij (mutaties met eigen uuid, idempotent, veldniveau).
- Winkels, sjablonen, instellingen en delen: `/api/lists/{list}/stores|templates|settings|members` (online, antwoord = nieuwe snapshot).
- `POST /api/lists/{list}/ingredients` zet receptingrediënten op een lijst ("Naam (hoeveelheid)", ontdubbelen, heropenen, winkel via product of standaard).
- Import uit de Home Assistant-add-on: `php artisan lists:import export.json` (herhaalbaar, `--replace`).
- Rechten: de eigenaar ziet alles; anderen zien hun eigen en met hen gedeelde lijsten (`ListAccess`). Onderdeel `lists` van de app.

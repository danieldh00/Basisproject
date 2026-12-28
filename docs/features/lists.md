# Lijstjes

Boodschappenlijst en andere lijstjes in de telefoon-app en op de pc: items toevoegen en afvinken (ook zonder bereik), winkels per lijst, sjablonen, suggesties tijdens het typen, delen per lijst en "Naar lijstje" vanuit een recept.

Where: `backend/app/Domains/Lists` (`ListSync`, `ListWriter`, `ListSnapshot`, `AddIngredients`, `ProductMatcher`, `ListImporter`)
Frontend: `frontend/src/pwa/lists` (wachtrij `store.ts`, `project.ts`), schermen `frontend/src/pwa/views/List*View.vue`, tab Lijstjes in `/pwa`; op de pc `/lijstjes` (`frontend/src/views/ListsView.vue`, toont dezelfde schermen in een paneel)
ADR: 0073, 0075, 0089, 0090

- `GET /api/lists/content` geeft alles in één antwoord; `POST /api/lists/sync` is de offline wachtrij (mutaties met eigen uuid, idempotent, veldniveau). Na 15 seconden zonder antwoord geldt de verbinding als weg en volgt een nieuwe poging.
- Een wijziging die de database om de inhoud weigert (SQLSTATE 22 of 23) wordt `dropped`, zodat de rest van de wachtrij doorloopt; bij elke andere databasefout blijft hij staan (`ListSync`). De productnaam in het winkelgeheugen is hoogstens 100 tekens. Een item bewerken stuurt alleen de aangeraakte velden.
- Winkels, sjablonen, instellingen en delen: `/api/lists/{list}/stores|templates|settings|members` (online, antwoord = nieuwe snapshot).
- `POST /api/lists/{list}/ingredients` zet receptingrediënten op een lijst ("Naam (hoeveelheid)", ontdubbelen, heropenen, winkel via product of standaard). De app telt een ingrediënt dat in twee stappen zit eerst op; verschillende eenheden blijven allebei in de tekst (`shoppingLines`).
- Rechten: de eigenaar ziet alles; anderen zien hun eigen en met hen gedeelde lijsten (`ListAccess`). "Al mijn lijstjes delen met" (instellingen van een lijstje, `PUT /api/lists/sharing`, `DefaultSharing`) deelt alle bestaande en nieuwe lijsten van de eigenaar met gekozen mensen. Onderdeel `lists` van de app.
- Telefoon-app: Lijstjes blijft staand als de telefoon kantelt (`frontend/src/pwa/upright.ts`; iOS negeert `orientation` in het manifest, dus het scherm wordt met CSS teruggedraaid). Tablets draaien wel mee.
- Telefoon-app: de weergave is `project(basiskopie, wachtrij)`; een wijziging staat direct op het scherm, ook offline (localStorage `lijstjes:base`/`lijstjes:queue`, van de gebruiker in `lijstjes:user`: dezelfde persoon houdt wachtende wijzigingen na opnieuw inloggen, voor iemand anders gaan ze eerst weg), elke 15 s en bij focus een sync. Een update van de app wordt alleen toegepast als de app verborgen is (nooit zichtbaar herladen). Twee tabbladen delen één opslag en nemen elkaars wijzigingen over (`storage`-event); weigert de server een wijziging, dan staat er kort een regel (`refusedLine`). Push bij wijzigingen van een ander staat standaard uit (ADR 0079). Een push met tag `list-*` ververst de offline kopie.

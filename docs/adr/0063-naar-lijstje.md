# ADR 0063: Recept-ingrediënten naar de boodschappenlijst

- Status: vervangen door ADR 0073 (2026-12-22: koppeling verwijderd, het onderblad gebruikt de eigen lijsten); was geaccepteerd (Daniël 2026-12-19: optie A, een onderblad op de receptpagina)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0054 (receptentracker), ADR 0053 (PWA)

## Besluit

- **Eigenaar koppelt de lijstenapp** in Instellingen → Koppelingen → Boodschappenlijst: adres en token. Het token staat
  versleuteld in `app_settings` (sleutel `shopping_list`) en komt nooit terug, alleen de laatste vier tekens. Opslaan en
  verwijderen vragen een recente wachtwoordbevestiging (HTTP 423), zoals de andere koppelingen. Geen migratie.
- **Alleen de queue-worker praat met de lijstenapp.** De app-container heeft geen uitgaand verkeer (ADR 0005). De
  eindpunten `POST /api/shopping-list/lists` en `POST /api/shopping-list/items` zetten daarom een `ShoppingListCallJob`
  klaar en antwoorden met 202 en een token; `GET /api/shopping-list/results/{token}` geeft `pending` of de uitkomst (vijf
  minuten bewaard in de cache). De PWA pollt dat per seconde, maximaal 30 keer.
- **Idempotent versturen.** Elke verzending krijgt een `Idempotency-Key`; wat al op de lijst staat wordt overgeslagen of
  heropend en komt terug als "x toegevoegd, y stonden er al". De taak probeert één keer.
- **Alleen de eigenaar.** De routes staan niet in `RestrictMembers::ALLOWED`, dus leden en het receptenaccount (ADR 0062)
  krijgen 403; de knop "Naar lijstje" verschijnt alleen als de koppeling bestaat en de status opgehaald kan worden.
- **Onderblad op het recept**: lijst kiezen (chips met aantal open items), ingrediënten aan- of uitvinken in de gekozen
  hoeveelheid. Basisvoorraad (zout, peper, olie, boter, suiker, water, bloem) en "naar smaak" staan standaard uit.
- **Risico:** de lijstenapp luistert vaak op een poort die ook via een tunnel bereikbaar is. Met een token is
  `/api/integration/` dan van buiten bereikbaar. Houd het adres in het thuisnetwerk of blokkeer dat pad in de tunnel
  (Access of WAF); het paneel zegt dit ook. Het gedeelde snelheidslimiet-teller achter de tunnel is niet per bron.

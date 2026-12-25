## Wat en waarom

<!-- Korte omschrijving. Verwijs naar de melding of taak (TAK-0001) als die er is. -->

## Checklist

- [ ] Rechten gecontroleerd (policy/middleware)
- [ ] Invoer gevalideerd met een FormRequest (body, query, params)
- [ ] Rate limit op nieuwe routes
- [ ] Tests op 401/403/404 en het goede pad
- [ ] Geen `SELECT *`, geen N+1, alleen benodigde kolommen
- [ ] Migratie past bij de vorige image (expand/contract, `/nieuwe-migratie`)
- [ ] Fragment in `changes/` (bij app-wijzigingen)
- [ ] Layouttest (bij schermwijzigingen)
- [ ] Nieuwe dependency onderbouwd (beslisladder, docs/ARCHITECTUUR.md)
- [ ] docs/STAND.md en zo nodig docs/adr/ bijgewerkt

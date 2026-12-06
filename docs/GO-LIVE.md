# Go-live-checklist

Tot de livegang: overal `noindex` (header `X-Robots-Tag` en `robots.txt` uit Caddy) en de balk
"In ontwikkeling" in de SPA. Pas live na het afvinken van alles hieronder.

## Beveiliging
- [ ] P0.6 opgeleverd: login, verplichte 2FA (TOTP) met noodrem, rate limits, sessie-hardening, auditlog
- [ ] ASVS L2-checklist doorlopen; audit M0 (security, techniek, structuur) afgerond, rapport in Excel
- [ ] Cloudflare Access actief op beide hostnames, alleen Daniël, 2FA bij de IdP
- [ ] Geen host-poorten gepubliceerd (`docker compose ps` toont geen `0.0.0.0:`)
- [ ] Databaserollen: app zonder DDL-rechten, niemand superuser behalve `postgres` (rooktest groen)
- [ ] Geheimen alleen op de server, rechten `secrets/` 0700 en bestanden 0444; sleutelbeleid (P0.8)
- [ ] Trivy-imagescan groen op de release-images

## Beheer
- [ ] Back-ups versleuteld met off-site kopie, automatische hersteltest groen (P0.8)
- [ ] Schijfbewaking met waarschuwing onder 20% vrij (P0.8)
- [ ] Mail via Microsoft Graph aan en getest met `mail:test` (ops/README.md "Mail via Microsoft Graph", ADR 0012)
- [ ] Incidentdraaiboek in `docs/` (P0.8)
- [ ] Timer `dashboard-update@dashboard-prod` actief en een update met terugrollen geoefend

## Livegang
- [ ] Eerste release `v1.0.0` gemaakt door de release-workflow; image `:stable` bestaat
- [ ] Productie: in `.env` `ROBOTS_TAG=all` en `ROBOTS_TXT_RULE="Allow: /"` zetten, dan servertaak 0002 met `--force`
- [ ] Balk "In ontwikkeling" uit in de productiebuild
- [ ] `docs/STAND.md` bijgewerkt

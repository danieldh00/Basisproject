# Go-live-checklist

Tot de livegang: overal `noindex` (header `X-Robots-Tag` en `robots.txt` uit Caddy) en de balk
"In ontwikkeling" in de SPA. Pas live na het afvinken van alles hieronder.

## Beveiliging
- [ ] P0.6 opgeleverd: login, verplichte 2FA (TOTP) met noodrem, rate limits, sessie-hardening, auditlog
- [ ] ASVS L2-checklist doorlopen; audit M0 (security, techniek, structuur) afgerond, rapport in Excel
- [ ] Cloudflare Access actief op beide hostnames, alleen Daniël, 2FA bij de IdP
- [ ] Geen host-poorten gepubliceerd (`docker compose ps` toont geen `0.0.0.0:`)
- [ ] Databaserollen: app zonder DDL-rechten, niemand superuser behalve `postgres` (rooktest groen)
- [ ] Geheimen alleen op de server, rechten `secrets/` 0700 en bestanden 0444; sleutelbeleid `docs/beveiliging/SLEUTELBELEID.md`, restic-wachtwoord in de wachtwoordmanager
- [ ] Trivy-imagescan groen op de release-images

## Toegang
- [ ] `CF_ACCESS_TEAM_DOMAIN` en `CF_ACCESS_AUD` ingevuld (ADR 0013). Controle: `sudo docker compose -p <stack> exec app wget -S -qO- http://web:8080/api/status` geeft 403 (geen Access-token), in de browser achter Access werkt de app

- [ ] MCP-koppeling (ADR 0019): Bypass in Access dekt alleen `/mcp`, `/oauth/token`, `/oauth/register` en `/.well-known/oauth-*`; controle: `https://<host>/oauth/authorize` en `https://<host>/` vragen nog om de Access-login

## Beheer
- [ ] Back-ups versleuteld met off-site kopie, automatische hersteltest groen (`ops/README.md`, ADR 0010)
- [ ] Gezondheidscheck (schijf < 20% vrij, containers, mislukte units, back-upleeftijd) actief en de ping-dienst waarschuwt
- [ ] Mail via Microsoft Graph aan en getest met `mail:test` (ops/README.md "Mail via Microsoft Graph", ADR 0012)
- [ ] `docs/INCIDENT.md` doorgelezen en een herstel uit back-up één keer met de hand geoefend
- [ ] Timer `dashboard-update@dashboard-prod` actief en een update met terugrollen geoefend

## Livegang
- [ ] Eerste release `v1.0.0` gemaakt door de release-workflow; image `:stable` bestaat
- [ ] Productie: in `.env` `ROBOTS_TAG=all` en `ROBOTS_TXT_RULE="Allow: /"` zetten, dan servertaak 0002 met `--force`
- [ ] Balk "In ontwikkeling" uit in de productiebuild
- [ ] `docs/STAND.md` bijgewerkt

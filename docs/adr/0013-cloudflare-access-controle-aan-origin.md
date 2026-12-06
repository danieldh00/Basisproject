# ADR 0013: Cloudflare Access-JWT controleren aan de origin

- Status: geaccepteerd (gekozen door Claude tijdens afwezigheid Daniël, 2026-12-06, uit audit M0-02; herzienbaar)
- Datum: 2026-12-06

## Context

Cloudflare Access staat vóór de tunnel, maar de app vertrouwde daar blind op. Wordt er een hostname aan de
tunnel gekoppeld zonder Access-beleid (een configfout), dan staat de app open voor internet met alleen de eigen
login en 2FA ertussen. Cloudflare raadt aan om de `Cf-Access-Jwt-Assertion` aan de origin te controleren.

## Besluit

- Globale middleware `RequireCloudflareAccess` (domein `Access`) controleert bij elk verzoek dat Laravel bereikt
  (`/api`, `/sanctum`; de SPA zelf serveert Caddy en raakt Laravel niet) de Access-JWT:
  RS256 met de sleutel van het `kid`, `aud` bevat de AUD-tag van de applicatie, `iss` is het teamdomein,
  `exp`/`nbf` met 60 s speling. Andere algoritmen worden geweigerd (geen `alg=none`/HS256-verwarring).
  Alleen `/up` is vrijgesteld (healthchecks van de containers).
- Geen dependency: Access publiceert de sleutels ook als PEM-certificaten (`public_certs`), en `openssl_verify`
  kan daar direct mee overweg.
- De `app`-container heeft geen internet. De scheduler (die heeft egress) haalt de sleutels elke minuut op
  (`access:refresh-certs`) en één keer bij het starten. Ze staan in de gedeelde cache, met een TTL van een dag,
  zodat een storing bij Cloudflare de eigenaar niet meteen buitensluit.
- Fail closed: is de controle aan maar staan er nog geen sleutels in de cache, dan volgt een 503 met `Retry-After`.
- Aan zodra `CF_ACCESS_TEAM_DOMAIN` en `CF_ACCESS_AUD` in de `.env` van de stack staan. Leeg = uit (lokaal, CI,
  rooktest). De go-live-afvinklijst eist dat beide zijn ingevuld.

## Gevolgen

- Een nieuwe sleutel na rotatie (standaard elke 6 weken) is binnen een minuut bekend. Tot die tijd kan een
  verzoek met het nieuwe token een 403 krijgen. Dat is acceptabel, omdat het vorige token nog 7 dagen geldig blijft.
- P5 (`/mcp` met eigen OAuth, mogelijk een Access-bypass) moet hier een expliciete vrijstelling krijgen, met
  een eigen authenticatie op die route. Vastleggen in de P5-ADR.

## Aanvulling (vervolg-PR na review)

- Staat de controle uit (beide waarden leeg) terwijl `APP_ENV=production`, dan schrijft de middleware hooguit elke
  10 minuten een `Log::error`. Servertaak 0006 telt foutregels per 11 minuten en slaat dus alarm zolang Access niet is
  ingesteld. Strenger dicht falen met een opt-out is bewust niet gekozen: de teststack heeft nog geen Access-waarden.
- Zonder `Cf-Access-Jwt-Assertion`-header volgt direct 403, nog vóór de sleutelcache wordt gelezen.


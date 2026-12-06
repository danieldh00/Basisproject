# ASVS L2: stand per hoofdstuk

Bijwerken wanneer een pakket een eis raakt. ✓ = gedekt, ◐ = deels, ○ = open, n.v.t. = past niet bij deze app.

| Hoofdstuk | Stand | Hoe |
|---|---|---|
| V1 Architectuur | ◐ | ADR's 0001-0009; dreigingsmodel volgt bij audit M0 |
| V2 Authenticatie | ✓ | Fortify, TOTP-2FA + herstelcodes, min. 12 tekens + HIBP, rate limits (ADR 0009) |
| V3 Sessiebeheer | ✓ | DB-sessies, versleuteld, HttpOnly/Secure/SameSite=strict, logout, noodrem |
| V4 Toegangscontrole | ◐ | `auth:sanctum` op elke route; één gebruiker, geen rollen. Policies per domein vanaf P1 |
| V5 Invoervalidatie | ◐ | FormRequests per endpoint (regel in CLAUDE.md); Zod in de SPA |
| V6 Cryptografie | ✓ | Laravel-encrypter (APP_KEY) voor 2FA-geheim, herstelcodes en sessies; bcrypt voor wachtwoorden |
| V7 Logging | ◐ | `audit_log` voor beveiligingsgebeurtenissen; centrale logs via stderr (P0.7), monitoring in P0.8 |
| V8 Gegevensbescherming | ◐ | Antwoorden met expliciete velden; back-ups versleuteld (P0.8) |
| V9 Communicatie | ✓ | TLS via Cloudflare, HSTS in Caddy (P0.7) |
| V10 Kwaadaardige code | ✓ | Gepinde actions, Dependabot, Trivy, CodeQL, gitleaks |
| V11 Bedrijfslogica | ○ | Vanaf P1 |
| V12 Bestanden | n.v.t. | Nog geen uploads |
| V13 API | ◐ | JSON-only, CSRF via Sanctum, throttle per route |
| V14 Configuratie | ◐ | Security-headers in Caddy, geheimen via `*_FILE`, debug uit in productie (P0.7) |

## Bekende gaten (opvolging)

- Een mislukte wachtwoordbevestiging (`/api/auth/user/confirm-password`) komt nog niet in het audit log, alleen de lockout na 10 pogingen (V7.1). Pakken we op in P0.8.
- Append-only van `audit_log` is nu een afspraak in de code. In P0.8 komt `REVOKE UPDATE, DELETE` voor de DB-rol `app` (V7.3).

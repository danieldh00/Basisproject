# ADR 0009: Inloggen met Fortify (headless), TOTP-2FA en audit log

- Status: geaccepteerd (binnen het goedgekeurde Fase 1-plan: "2FA TOTP via Fortify + herstelcodes")
- Datum: 2026-12-06

## Context

Eén gebruiker, publiek bereikbaar via Cloudflare Tunnel, doel ASVS L2. Cloudflare Access staat ervoor, maar de app moet
zelfstandig veilig zijn (eigen 2FA). De SPA praat via Sanctum-sessiecookies met de API (ADR 0002).

## Besluit

- **Laravel Fortify** zonder views, routes onder `/api/auth` (web-middleware: sessie + CSRF via `/sanctum/csrf-cookie`).
  Aan: inloggen/uitloggen, wachtwoord wijzigen (min. 12 tekens, check tegen datalekken), TOTP-2FA met bevestiging
  en herstelcodes, wachtwoordbevestiging vóór 2FA-wijzigingen. Uit: registratie, wachtwoord-reset per mail, passkeys.
- **Rate limits**: inloggen 5/min per account+IP en 20/min per IP; 2FA-code 5/min per inlogpoging; alle overige auth-routes 10/min per gebruiker (of IP). Een 429 komt in het audit log.
- **Sessies**: database, versleuteld, `HttpOnly`, `Secure` en `SameSite=strict` als standaard.
- **Noodrem** (alleen server-CLI): `php artisan auth:revoke-sessions <email>` en `php artisan auth:reset-2fa <email>`.
- **Audit log**: domein `Audit`, tabel `audit_log` (append-only) voor inloggen, mislukte pogingen, lockout, 2FA-wijzigingen,
  herstelcodegebruik, wachtwoordwijziging en noodrem. Nooit wachtwoorden of codes in `context`.
- **Security-headers** (CSP, HSTS, frame-ancestors, enz.) zet Caddy (P0.7); Laravel dupliceert ze niet.

## Gevolgen

- Fortify 1.44 trekt `laravel/passkeys` en de WebAuthn-bibliotheken mee als harde dependency, ook al staat de
  passkeys-feature uit. Geaccepteerd: officieel Laravel-pakket, geen eigen 2FA-code.
- De wachtwoordcheck gebruikt sinds ADR 0108 een meegeleverde lijst in plaats van Have I Been Pwned.
- Een verloren authenticator zonder herstelcodes vergt serverwerk (noodrem), bewust zonder webroute.
- Na een wachtwoordwijziging blijft de eigen sessie geldig (`AuthenticateSession` slaat de nieuwe hash op). Alle andere sessies worden bij hun volgende verzoek (`/api` en `/api/auth`) afgemeld door Sanctums `AuthenticateSession`, die ook in `fortify.middleware` staat (ASVS 3.3.3).
- Afwijking op de FormRequest-regel (`backend/CLAUDE.md`): `/api/auth/*` valideert in de controllers van Fortify en in de actions (`Validator::make`). Bouw daar geen FormRequests omheen; eigen routes blijven FormRequests gebruiken.
- 2FA is verplicht: middleware `RequireConfirmedTwoFactor` op de hele `api`-groep geeft 403 (`code: two_factor_required`) zolang `two_factor_confirmed_at` leeg is. Alleen `/api/me` en `/api/status` blijven open, plus de Fortify-routes voor het instellen. Nieuwe routes zijn daardoor standaard beschermd. In tests: `User::factory()->withTwoFactor()`.
- Bewust geen login-limiet per account over alle IP's heen. Cloudflare Access staat vóór de app, dus een aanvaller met veel IP's bereikt de login niet zonder Access-MFA. Een accountlimiet zou vooral de mogelijkheid geven om de eigenaar buiten te sluiten. 2FA en de wachtwoordcheck dekken de rest. Aanvulling 2026-12-28: veel foute wachtwoorden op één account geven een mail aan dat account, nog steeds zonder te blokkeren. IPv6 telt in de limieten per /64.

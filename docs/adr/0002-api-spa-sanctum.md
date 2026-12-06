# ADR 0002: Laravel-API + Vue-SPA in één repo, Sanctum SPA-cookies

- Status: geaccepteerd
- Datum: 2026-12-05

## Context

Daniël wil Laravel als API en Vue als frontend. Opties: Inertia (Laravel rendert Vue-pagina's),
of een losse SPA die een JSON-API aanspreekt.

## Besluit

- Monorepo met `backend/` (Laravel 13, pure API) en `frontend/` (Vue 3, TypeScript strict, Vite).
- Authenticatie via Laravel Sanctum in SPA-modus: sessiecookies, CSRF via `/sanctum/csrf-cookie`.
  Geen bearer-tokens in de browser.
- SPA en API op **één origin**: de webcontainer serveert de SPA en proxyt `/api` en `/sanctum` naar Laravel.
  In development doet Vite dat.
- Het API-contract wordt in een later pakket vastgelegd als OpenAPI; frontend-types en Zod-schema's volgen daaruit.

## Gevolgen

- Geen CORS nodig, cookies `SameSite=Strict`, `Secure` in productie.
- Twee toolchains (Composer en npm) en twee sets checks in CI.
- Inertia is afgewezen omdat Daniël een expliciete scheiding tussen API en frontend wil.

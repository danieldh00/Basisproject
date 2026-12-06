# frontend/CLAUDE.md

Vue 3 + TypeScript strict + Vite als SPA. Praat met de API via dezelfde origin (`/api`, `/sanctum`).
In development proxyt Vite die paden naar `php artisan serve` op poort 8000.

## Structuur

- `src/api/<onderwerp>.ts`: API-client per domein. Elk antwoord heeft een Zod-schema; types komen uit
  `z.infer`, nooit los ernaast getypt. Voorbeeld: `src/api/status.ts`.
- `src/api/http.ts`: gedeelde client (`api.request(pad, { method, body, schema })`). Regelt Sanctum-CSRF
  (`XSRF-TOKEN` → `X-XSRF-TOKEN`, één retry bij 419) en same-origin cookies. Nooit zelf `fetch` aanroepen.
- `src/api/errors.ts`: `ApiError` (met Nederlandse `userMessage`), `ApiValidationError` (422, `fieldErrors`)
  en `ApiContractError` (antwoord wijkt af van het schema).
- `src/views/`: schermen (één per route). `src/components/`: herbruikbare onderdelen.
- Tests naast de code in `__tests__/`.

## Regels

- Geen `any`; ESLint `strictTypeChecked` en `vue-tsc` moeten schoon zijn.
- Visueel werk: eerst een mockup met 3 opties, dan pas bouwen.
- Teksten in het Nederlands. Tijden tonen in Europe/Amsterdam.

## Tests

| Soort | Waar | Commando |
|---|---|---|
| Unit (Vitest) | `src/**/__tests__/` | `npm test` |
| E2e, layout, axe (Playwright) | `e2e/` | `npm run test:e2e` |

- Playwright draait tegen de productiebuild (`vite preview`) op 1440 en 375 px. De API wordt per test
  gemockt (`e2e/support/api-mock.ts`); er is geen backend nodig.
- Nieuwe route? Voeg het scherm toe aan `e2e/support/screens.ts`. Dan krijgt het automatisch een
  layouttest (overflow, overlap, afgekapte tekst, klikdoelen ≥ 24 px; DOM/CSS, geen screenshots) en een
  axe-controle (WCAG 2.2 AA).
- Op een PR draaien alleen de gewijzigde schermen; bij gedeelde code (componenten, stijlen, router,
  testsetup) alle schermen. 's Nachts en op `master` draait de volledige suite (`.github/workflows/e2e.yml`).
- Bewust overlappende elementen (overlays) krijgen `data-layout-ignore`.
- Lokaal met een voorgeïnstalleerde Chromium: `PW_CHROMIUM_PATH=/pad/naar/chrome npm run test:e2e`.

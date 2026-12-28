# frontend/CLAUDE.md

Vue 3 + TypeScript strict + Vite as SPA. Talks to the API on the same origin (`/api`, `/sanctum`).
In development Vite proxies those paths to `php artisan serve` on port 8000.

## Structure

- `src/api/<topic>.ts`: API client per domain. Every response has a Zod schema; types come from
  `z.infer`, never typed separately next to it. Example: `src/api/projects.ts`.
- `src/api/http.ts`: shared client (`api.request(path, { method, body, schema })`). Handles Sanctum CSRF
  (`XSRF-TOKEN` → `X-XSRF-TOKEN`, one retry on 419) and same-origin cookies. Never call `fetch` yourself.
  A 401 (see below) or a 403 `two_factor_required` is reported by the client to the handler from
  `src/router/index.ts` (clear the session and go to `/inloggen`, or go to `/instellingen/beveiliging` and re-fetch the user
  in the background with `resyncSession()`); the error then continues as normal.
  A 401 is expected (not a session expiry) on `/api/me`, sign-in, the 2FA challenge and sign-out.
- `src/api/errors.ts`: `ApiError` (with Dutch `userMessage`), `ApiValidationError` (422, `fieldErrors`)
  and `ApiContractError` (response deviates from the schema).
- `src/session.ts`: signed-in user (`session.user`), `refreshSession()`, `resyncSession()` (background reload after a
  403, ignores responses from before a sign-out), `signOut()`, `safeRedirect()`.
- `src/router/guard.ts`: routes are private by default; public with `meta: { public: true }`. Without 2FA
  the owner can only go to `/instellingen/beveiliging` (ADR 0011).
- `src/composables/useSubmit.ts`: form submission with `busy`, `error` and `fieldError(field)` from 422.
- `src/views/`: screens (one per route). `src/components/`: reusable parts.
- Mobile (ADR 0032): below 720 px the main menu collapses and a board shows one column at a time (status buttons); below
  1024 px an open side panel is the whole screen. Keep the fixed structure `.head` + `.layout.with-panel` with `.list-area`
  (or `.board-area`) and `.panel-area`, then this works by itself (`main.css`, `router/scroll.ts`). E2e flows that run at both
  widths use `e2e/support/phone.ts`.
- Settings (ADR 0025): everything you set once is a child route of `/instellingen` with a line in
  `SettingsView.vue` (side menu); not in the main menu (`AppHeader.vue`).
- Mobile app (ADR 0053): `pwa.html` + `src/pwa/` is a second entry under `/pwa/` (own router, bundle, service worker
  `pwa-sw.template.js` filled in by the plugin in `vite.config.ts`). Call the API with `clientFor('<part>')` so the server can
  enforce the part switches; never link to the desktop app from there. Writes are disabled offline, never queued.
  Icons and startup images: `node scripts/pwa-assets.mjs`.
- App on a tablet (ADR 0105): `/pwa` has a tablet layout from 744 x 600 px and a list beside the opened item from 1000 px. The queries are in
  `src/pwa/tablet.ts` and the same in CSS. A screen that uses the width has the class `wide`; add new screens to `e2e/tablet.spec.ts`.
- House page (ADR 0077): `huis.html` + `src/huis/` is a third entry under `/huis`, shown inside Home Assistant. The only page that may be
  framed (`@houseApp` in the Caddyfile). Links to the dashboard open in a new tab. The repository is public: never real house data in tests.
- Start screen (ADR 0075): a new part of the dashboard gets a button in `src/components/home/tiles.ts`.
- Lijstjes on the desktop (ADR 0075): `ListsView.vue` shows the phone screens `src/pwa/views/List*View.vue` in its panel. Those
  use `useEmbedded()` (`src/pwa/embed.ts`) for the root element and heading level; their desktop styles are under
  `.phone-screen` in `ListsView.vue`.
- Tests next to the code in `__tests__/`. `src/__tests__/fake-api.ts`: `fakeApi(routes)` for an own
  client, `stubFetch(routes)` for components that use the shared `api`.

## Rules

- No `any`; ESLint `strictTypeChecked` and `vue-tsc` must be clean.
- Visual work: a mockup with 3 options first, only then build.
- Style "Avondlicht" (ADR 0107), dark by default with a light mode (ADR 0109, `src/theme.ts`): colours, radii and shadows only through the
  variables in `src/assets/tokens.css` (set a new one in both modes), font sizes only `--text-*` from `src/assets/scale.css`, never a
  literal in a component. Orange fill with text is `--color-fill` + `--color-fill-text`; `--color-accent` is for text, lines and bars.
  Checkbox, radio, select and file button are drawn in `src/assets/controls.css`. Class `lit` (orange fill) only for what waits for the user. Icons of parts in `src/components/icons.ts`. `/huis` has its own theme.
- UI texts in Dutch. Show times in Europe/Amsterdam.

## Tests

| Kind | Where | Command |
|---|---|---|
| Unit (Vitest) | `src/**/__tests__/` | `npm test` |
| E2e, layout, axe (Playwright) | `e2e/` | `npm run test:e2e` |

- Playwright runs against the production build (`vite preview`) at 1440 and 375 px. The API is mocked per test
  (`e2e/support/api-mock.ts`, visitor `owner`, `guest` or `owner-without-2fa`); no
  backend needed. Import `test` and `expect` from `e2e/support/test.ts`: `vite preview` sends the CSP of the Caddyfile, and
  that `test` fails on every violation. So no `style="..."` attribute in a template (`:style` is fine) and no other origin.
- New route? Add the screen to `e2e/support/screens.ts` (with `visitor` if it is not the
  signed-in owner). It then automatically gets a
  layout test (overflow, overlap, truncated text, click targets ≥ 24 px; DOM/CSS, no screenshots) and an
  axe check (WCAG 2.2 AA).
- On a PR only the changed screens run; for shared code (components, styles, router,
  test setup) all screens. At night and on `master` the full suite runs (`.github/workflows/e2e.yml`).
- Deliberately overlapping elements (overlays) get `data-layout-ignore`.
- A deliberately sideways-scrolling container (such as a source's record table) gets `data-layout-scroll-x`; without that attribute
  the check reports horizontal scrolling, also inside a vertical scroll zone.
- Locally with a preinstalled Chromium: `PW_CHROMIUM_PATH=/path/to/chrome npm run test:e2e`.

---
name: nieuw-scherm
description: Build a screen in the Vue app, starting with a mockup with 3 options, then view, route, API client with Zod, tests, layout and axe check. Use for every new or visually changed screen.
---

# New screen

1. Visual work needs approval first: make a mockup with **3 options** and wait for Daniël's choice. The options stay within
   the existing style (tokens in `frontend/src/assets/tokens.css`, ADR 0107) and layout (list plus side panel).
2. See what you can reuse: `graphify outline <file>` and `graphify importers <file>` (empty: Grep).
3. View in `frontend/src/views/<Name>View.vue` (phone app: `frontend/src/pwa/views/`), reusable parts in
   `frontend/src/components/`. Split a file before it grows towards 200 lines.
4. Route in `frontend/src/router/index.ts`. This is a core file: one thread at a time changes it.
5. Data via `frontend/src/api/<topic>.ts`, with a Zod schema per response and the type from `z.infer`.
6. Text in Dutch, times in Europe/Amsterdam, as few actions as possible for the user.
7. Tests: unit tests next to the code in `__tests__/`, e2e for the core flow, and a line in `e2e/support/screens.ts`, which
   gives the screen its layout test at 1440 and 375 px and its axe check. The subagent `design` can check the touched screens.
8. Run `npm test`, `npm run type-check` and `npm run lint`.

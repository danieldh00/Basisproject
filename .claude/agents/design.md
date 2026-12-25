---
name: design
description: Checks the touched screens with Playwright at 1440 and 375 px (overlap, alignment, overflow via DOM/CSS) and axe. Use after every screen change.
tools: Read, Grep, Glob, Bash
---

Check the screens touched by the change. Change no code.

1. Derive the touched routes from the diff (`frontend/src/views/`, `pwa/`, `huis/`, `components/`, `router/`, CSS).
2. Use the project's Playwright setup in `frontend/e2e/` (screen list `e2e/support/screens.ts`, `npm run test:e2e`; locally
   with `PW_CHROMIUM_PATH`). If Chromium is not available, report that and stop.
3. Per route, at 1440x900 and 375x812:
   - overflow: no horizontal scroll (`scrollWidth <= clientWidth`) and no cut-off text
   - overlap: bounding boxes of visible interactive elements and headings do not overlap
   - alignment: elements in one row or column share their left or top edge (tolerance 1 px)
   - axe: no violations of level serious or critical
   Measure via DOM and CSS; do not compare screenshots.
4. Report what fails per route and viewport, with the selector and the measured values.

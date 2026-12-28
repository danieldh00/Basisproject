# Design style (Avondlicht)

One style for the dashboard and the app, dark by default: navy surfaces, cream text, orange accent, font Sora. A light mode (cream page, white cards) is one tap away: "Licht" in the menu of the dashboard, "Weergave" under Meer or the menu behind the initials in the app. The choice is kept per device. A card or tile filled with orange always means "this waits for you".

Where: `frontend/src/assets/tokens.css` (all colours of both modes, radii, shadows, class `lit`), `frontend/src/assets/scale.css` (font sizes), `frontend/src/assets/controls.css` (checkbox, radio, select, file button), `frontend/src/theme.ts` and `frontend/public/theme.js` (the switch), `frontend/src/assets/main.css`, `frontend/src/components/icons.ts`, `frontend/src/components/AppHeader.vue` (menu rail from 720 px)
Not on `/huis`: that page has its own colours in `frontend/src/huis/theme.css`.
ADR: 0107, 0109

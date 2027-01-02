# Mobile app: shell and switch

an installable app on /pwa with its own screens, tab bar (Meer opens a quick menu with the wine cellar and account), offline copy and silent updates; the owner switches the app and each part on or off and links roles in Instellingen → App, enforced by the server. Only `.app-scroll` scrolls, never the page (ADR 0079). The frame `#app` is `100%` high, and `100dvh` only on iOS: Chrome on Android can report a `dvh` that is too tall in an installed app. The offline copy includes which parts are on (`/api/pwa/config`), so the tabs are there without a connection.

On a tablet (from 744 × 600 px) the tab bar is a menu on the left, screens with the class `wide` use the width, and from 1000 px an opened task, wine or list has its list beside it (`MasterPane.vue`, `tablet.ts`, ADR 0105).

Where: `frontend/pwa.html`, `frontend/src/pwa`, `frontend/pwa-sw.template.js`, `backend/app/Domains/Pwa`, `ops/docker/web/Caddyfile`
ADR: 0053, 0079, 0105

# Mobile app: shell and switch

an installable app on /pwa with its own screens, tab bar (Meer opens a quick menu with the wine cellar and account), offline copy and silent updates; the owner switches the app and each part on or off and links roles in Instellingen → App, enforced by the server. Only `.app-scroll` scrolls, never the page (ADR 0079).

Where: `frontend/pwa.html`, `frontend/src/pwa`, `frontend/pwa-sw.template.js`, `backend/app/Domains/Pwa`, `ops/docker/web/Caddyfile`
ADR: 0053, 0079

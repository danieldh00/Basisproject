# Status monitor

Checks every 15 minutes whether the applications of the projects still work, through a secured health API (with urgent log entries that become tickets) or through a plain URL that must answer 200, and shows the state in the desktop menu "Status" and in the phone app.

Where: `backend/app/Domains/Monitor` (`MonitorRun`, `MonitorClient`, `HealthParser`, `MonitorTickets`, `MonitorAlerts`), `docs/health-contract.md`, `frontend/src/views/MonitorsView.vue`, `frontend/src/components/monitors`, `frontend/src/pwa/views/StatusView.vue`
ADR: 0071, 0072, 0089, 0090

Several monitors per project are possible; each is linked to a project (tickets go to its board, its members see the state read-only and get a push) or to nobody (owner only, no tickets). Only the owner adds, changes and removes monitors, and sets the bearer token of a health API (encrypted, after a password confirmation, never shown again). A monitor goes down after two failed runs in a row; one outage makes one ticket; a ticket that holds text written by the application quotes it as untrusted data; every ticket is accepted work right away, without an approval step; a recurring urgent log line makes one ticket while that ticket is open (the repeats are counted). Mail goes to up to five addresses set per monitor; push uses the existing push part of the phone app. Calls run in the queue worker only, never follow redirects and refuse loopback and link-local addresses. Schedule: `monitors:check` every 15 minutes, `monitors:prune` daily (checks 30 days).

Follow-up (ADR 0072): a monitor can be muted for 1, 4 or 24 hours (still checked, no tickets, mail or push; `muted_until`), https addresses get a certificate expiry check every 6 hours (a ticket and alert from 14 days, kind `ssl` incident, `SslExpiry`), the start screen has a "Status" tile (`HomeView.vue`) and the owner's MCP tool `list-monitors` reads the state of every monitor.

A monitor that is switched off, or a health API without a token, is `unknown` and never an outage (`Monitor::rest`). The alert mail is queued with retries.

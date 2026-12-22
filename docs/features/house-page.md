# Live house page (step 2 of 6: test page)

Page under `/huis` that Home Assistant shows in an iframe: sign in on the page itself, then one live value of a configured Home Assistant sensor. The 3D house follows in later steps.

Where: `backend/app/Domains/House` (`HouseListener`, `HomeAssistantClient`, `HouseWatch`), `frontend/huis.html`, `frontend/src/huis`, `frontend/src/components/koppelingen/HomeAssistantPanel.vue`, `ops/docker/web/Caddyfile` (`@houseApp`), `ops/docker/app/entrypoint.sh` (scheduler)
ADR: 0077

Owner only. Address, token (encrypted, never shown again) and sensor are set in Instellingen → Koppelingen → Home Assistant. Only that address may embed `/huis`; every other page stays blocked in a frame. `house:listen` runs next to the scheduler and reads the sensor every 2 seconds, only while the page is open.

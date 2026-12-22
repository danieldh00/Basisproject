# Live house page (step 3 of 6: the empty house in 3D)

Page under `/huis` that Home Assistant shows in an iframe: sign in on the page itself, then the owner's house in 3D. Open a level, tap a room for its size, rotate, zoom and pan; one live value of a configured sensor in the corner. Devices, power flows and controls follow in later steps.

Where: `backend/app/Domains/House` (`HouseListener`, `HomeAssistantClient`, `HouseWatch`, `HouseModel`), `frontend/huis.html`, `frontend/src/huis` (`model/schema.ts` = the house file, `scene/` = Three.js, `demo/` = invented example), `frontend/src/components/koppelingen/HomeAssistantPanel.vue` and `HouseModelForm.vue`, `ops/docker/web/Caddyfile` (`@houseApp`), `ops/docker/app/entrypoint.sh` (scheduler)
ADR: 0077, 0078

Owner only. Address, token (encrypted, never shown again), sensor and the house file (measurements as JSON, encrypted) are set in Instellingen → Koppelingen → Home Assistant. A real house file never goes into this repository. Only the connected address may embed `/huis`; every other page stays blocked in a frame. `house:listen` runs next to the scheduler and reads the sensor every 2 seconds, only while the page is open. `/huis/voorbeeld` shows the invented house.

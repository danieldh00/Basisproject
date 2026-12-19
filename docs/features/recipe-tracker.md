# Recipe tracker

Recipes per cooking device (kamado, Instant Pot Pro, Le Creuset, RVS pan) and sauces, added by Claude over MCP and cooked from the phone app with an amount stepper, heat levels, timers and drawn steps.

Where: `backend/app/Domains/Recipe`, `backend/app/Domains/Mcp/Tools/Recipes`, `frontend/src/pwa/views/Recipe*.vue`, `frontend/src/pwa/views/CookView.vue`, `frontend/src/pwa/recipes`
ADR: 0054, 0058

Push when a cook-view step timer ends: `CookTimerController` (`POST`/`DELETE /api/recipes/timers`), `CookTimerScheduler`, `SendCookTimerJob` (delayed job, cancelled through a cache token), sent via `PushNotifier`.

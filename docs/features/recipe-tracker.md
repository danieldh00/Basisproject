# Recipe tracker

Recipes per cooking device (kamado, Instant Pot Pro, Le Creuset, RVS pan) and sauces, added by Claude over MCP or by hand in the app (wizard) and cooked from the phone app with an amount stepper, heat levels, timers and a realistic picture per step.

Where: `backend/app/Domains/Recipe`, `backend/app/Domains/Mcp/Tools/Recipes`, `frontend/src/pwa/views/Recipe*.vue`, `frontend/src/pwa/views/CookView.vue`, `frontend/src/pwa/recipes`
ADR: 0054, 0058, 0059, 0060, 0061, 0064, 0106

On a tablet the recipe and the cook view have two columns (step and picture left, ingredients, heat and timer right) and the recipe list shows photos (ADR 0105).

Photo download safety net: `recipes:fetch-images` (every 5 min) re-queues recipes that still wait for their photo; any job failure ends as `image_error` (`download` or `job:<class>`), never as an endless "pending".

Push when a cook-view step timer ends: `CookTimerController` (`POST`/`DELETE /api/recipes/timers`), `CookTimerScheduler`, `SendCookTimerJob` (delayed job, cancelled through a cache token), sent via `PushNotifier`. Tapping it opens the step of the timer with the chosen amount (`s` counts from 0, `n` is the amount).

Ingredient lines can name the step they are used in (`step`, column `step_position`); the cook view shows them with that step ("Nodig voor deze stap") and as a hint under "Straks". `update-recipe` refuses another number of steps without the ingredients when these name a step.

The cooking session stays open when you leave the cook view (`frontend/src/pwa/recipes/cookSession.ts`, `CookBanner.vue`): step, amount and timers are kept in localStorage and a banner leads back. Starting another recipe asks first, a timer signals its end once, and signing out ends the session.

Every recipe has a photo: `create-recipe` requires `image_url` (https); `FetchRecipeImageJob` downloads it on the queue worker with SSRF guards (`RecipeImageFetcher`, `PublicHost`), re-encodes it via `ReportImage` and stores it in `recipe_images`; `GET /api/recipes/{recipe}/image` serves it and the recipe page shows it as hero (ADR 0061).

By hand: `POST /api/recipes` (`StoreRecipeController`, `StoreRecipeRequest`) uses the same `RecipeInput` rules and `RecipeWriter::create` as `create-recipe`; the photo is an uploaded `image` (base64, shrunk by the phone, stored directly with `source_url` `upload:<uuid>`) or an `image_url`. Wizard: `frontend/src/pwa/views/NewRecipeView.vue`, `frontend/src/pwa/recipes/draft.ts`, `photo.ts`. Owner only (ADR 0064). Numbers are read by `frontend/src/pwa/number.ts` ("€ 12,50", "1.250").

Pictures: rendered 3D images that ship with the app (`frontend/src/pwa/recipes/art/`), one tile per device and about 80 for the steps. `sceneFor()` in `frontend/src/pwa/recipes/scenes.ts` picks one from the words of the step, the device and the title; without a match the cook view shows the `illustration_svg` of the step, if any (ADR 0106).

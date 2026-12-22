# Shopping list integration

The owner links the list app (address and token, Instellingen → Koppelingen → Boodschappenlijst); a recipe sends its ingredients in the chosen amount to one of its lists ("Naar lijstje" bottom sheet on the recipe page). Staples and "to taste" lines start unchecked.

Where: `backend/app/Domains/ShoppingList`, `frontend/src/api/shoppingList.ts`, `frontend/src/components/koppelingen/ShoppingListPanel.vue`, `frontend/src/pwa/components/ShoppingSheet.vue`
ADR: 0063

The app container has no egress: `POST /api/shopping-list/lists|items` queue a `ShoppingListCallJob` (202 + token), `GET /api/shopping-list/results/{token}` returns the outcome from the cache. Token encrypted in `app_settings`. Owner only (not in `RestrictMembers::ALLOWED`).

Small amounts are sent as something you buy (`frontend/src/pwa/recipes/purchase.ts`): spoon units become 1 bottle (liquids) or 1 jar, fractions of whole pieces round up. Shop per product is chosen by the list app, not the dashboard.

The items answer may carry `stores` (item text => shop); the sheet shows a count per shop after sending. Missing field = nothing shown.

Let op (ADR 0073): "Naar lijstje" in de app gebruikt sinds de omschakeling de eigen lijsten (`docs/features/lists.md`); deze koppeling met de oude lijstenapp dient alleen nog voor de import.

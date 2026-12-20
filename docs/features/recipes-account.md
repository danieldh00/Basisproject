# Recipes account

a user role for someone who only cooks: own recipes and wine cellar in the mobile app (ADR 0069), cook timers, push and an own MCP connection with only the recipe and wine tools; no projects, reports or settings.

Where: `backend/app/Domains/Team/RestrictMembers.php` (RECIPES_ALLOWED), `backend/app/Domains/Pwa/PwaSettings.php`, `frontend/src/components/users/UserPanel.vue`
ADR: 0062, 0069
